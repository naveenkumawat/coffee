<?php

namespace App\Services\Workforce;

use App\Models\AuditEvent;
use App\Models\HrAttendance;
use App\Models\HrEmployee;
use App\Models\HrExpense;
use App\Models\HrPayrollPeriod;
use App\Models\HrPayrollRule;
use App\Models\HrPayslip;
use App\Models\HrShift;
use App\Models\User;
use App\Services\Finance\LedgerService;
use Illuminate\Validation\ValidationException;

class PayrollService
{
    public function __construct(
        private WorkforceService $workforce,
        private LedgerService $ledger,
    ) {}

    /**
     * @param  array<string, mixed>  $value
     */
    public function setRule(string $key, array $value): HrPayrollRule
    {
        $row = HrPayrollRule::query()->where('key', $key)->first();
        if ($row === null) {
            return HrPayrollRule::query()->create(['key' => $key, 'value' => $value]);
        }
        $row->forceFill(['value' => $value])->save();

        return $row->fresh() ?? $row;
    }

    /**
     * @return array<string, mixed>
     */
    public function rule(string $key, array $default = []): array
    {
        return HrPayrollRule::query()->where('key', $key)->first()?->value ?? $default;
    }

    public function openPeriod(string $starts, string $ends): HrPayrollPeriod
    {
        return HrPayrollPeriod::query()->create([
            'starts_on' => $starts,
            'ends_on' => $ends,
            'status' => 'open',
        ]);
    }

    public function draftPayslip(HrPayrollPeriod $period, HrEmployee $employee, string $allowances = '0.00', string $deductions = '0.00'): HrPayslip
    {
        $existing = HrPayslip::query()
            ->where('hr_payroll_period_id', $period->id)
            ->where('hr_employee_id', $employee->id)
            ->first();
        if ($existing !== null) {
            return $existing;
        }

        $hours = '0.00';
        $overtime = '0.00';
        $punches = HrAttendance::query()
            ->where('hr_employee_id', $employee->id)
            ->where('status', 'closed')
            ->whereDate('clock_in_at', '>=', $period->starts_on)
            ->whereDate('clock_in_at', '<=', $period->ends_on)
            ->get();
        foreach ($punches as $punch) {
            $shift = $punch->hr_shift_id ? HrShift::query()->find($punch->hr_shift_id) : null;
            $hours = bcadd($hours, $this->workforce->workedHours($punch), 2);
            $overtime = bcadd($overtime, $this->workforce->overtimeHours($punch, $shift), 2);
        }

        $multiplier = (string) ($this->rule('overtime_multiplier', ['value' => '1.50'])['value'] ?? '1.50');
        $pfPercent = (string) ($this->rule('employee_pf_percent', ['value' => '0.00'])['value'] ?? '0.00');
        $baseHours = bcsub($hours, $overtime, 2);
        $base = bcmul($baseHours, (string) $employee->hourly_rate, 2);
        $otPay = bcmul(bcmul($overtime, (string) $employee->hourly_rate, 2), $multiplier, 2);
        $gross = bcadd(bcadd($base, $otPay, 2), $allowances, 2);
        $statutory = bcmul($gross, bcdiv($pfPercent, '100', 4), 2);
        $net = bcsub(bcsub($gross, $deductions, 2), $statutory, 2);
        $snapshot = [
            'hours' => $hours,
            'overtime_hours' => $overtime,
            'hourly_rate' => (string) $employee->hourly_rate,
            'base' => $base,
            'overtime_pay' => $otPay,
            'allowances' => $allowances,
            'deductions' => $deductions,
            'statutory' => ['employee_pf_percent' => $pfPercent, 'employee_pf' => $statutory],
            'disclaimer' => 'Configurable deductions only. Not a claim of statutory payroll compliance.',
        ];

        return HrPayslip::query()->create([
            'hr_payroll_period_id' => $period->id,
            'hr_employee_id' => $employee->id,
            'snapshot' => $snapshot,
            'gross' => $gross,
            'net' => $net,
            'status' => 'draft',
            'payment_status' => 'unpaid',
            'idempotency_key' => 'payroll-'.$period->id.'-'.$employee->id,
        ]);
    }

    public function approve(HrPayslip $payslip, User $actor): HrPayslip
    {
        if (! $actor->hasPermission('payroll.approve')) {
            throw ValidationException::withMessages(['payroll' => 'Not allowed to approve payroll.']);
        }
        if ($payslip->status === 'approved') {
            return $payslip;
        }

        $this->ledger->post('Payroll '.$payslip->idempotency_key, [
            ['code' => '5200', 'debit' => (string) $payslip->gross],
            ['code' => '2200', 'credit' => (string) $payslip->gross],
        ], $payslip->idempotency_key);

        $payslip->forceFill(['status' => 'approved'])->save();
        AuditEvent::query()->create([
            'actor_type' => User::class,
            'actor_id' => $actor->id,
            'action' => 'hr.payroll.approved',
            'subject_type' => HrPayslip::class,
            'subject_id' => $payslip->id,
            'payload' => ['net' => (string) $payslip->net],
        ]);

        return $payslip->fresh() ?? $payslip;
    }

    public function recordPayment(HrPayslip $payslip): HrPayslip
    {
        $payslip->forceFill(['payment_status' => 'recorded'])->save();

        return $payslip->fresh() ?? $payslip;
    }

    public function submitExpense(HrEmployee $employee, string $kind, string $amount, string $memo, string $key): HrExpense
    {
        $existing = HrExpense::query()->where('idempotency_key', $key)->first();
        if ($existing !== null) {
            return $existing;
        }

        return HrExpense::query()->create([
            'hr_employee_id' => $employee->id,
            'kind' => $kind,
            'amount' => $amount,
            'memo' => $memo,
            'idempotency_key' => $key,
            'status' => 'pending',
        ]);
    }

    public function approveExpense(HrExpense $expense, User $actor): HrExpense
    {
        if (! $actor->hasPermission('hr.manage')) {
            throw ValidationException::withMessages(['expense' => 'Not allowed to approve expenses.']);
        }
        if ($expense->status === 'approved') {
            return $expense;
        }
        $this->ledger->recordExpense('Employee '.$expense->hr_employee_id, (string) $expense->amount, 'hr-exp-'.$expense->id);
        $expense->forceFill(['status' => 'approved'])->save();

        return $expense->fresh() ?? $expense;
    }
}
