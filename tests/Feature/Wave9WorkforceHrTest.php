<?php

namespace Tests\Feature;

use App\Models\HrAttendance;
use App\Models\HrEmployee;
use App\Models\HrPayslip;
use App\Models\JournalEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenant\TenantServiceInterface;
use App\Services\Workforce\PayrollService;
use App\Services\Workforce\WorkforceReportingService;
use App\Services\Workforce\WorkforceService;
use App\Services\Workforce\WorkforceTaskService;
use App\Support\Tenant\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Wave9WorkforceHrTest extends TestCase
{
    use RefreshDatabase;

    public function test_roster_attendance_leave_and_overnight_shift(): void
    {
        Carbon::setTestNow('2026-01-01 21:00:00');
        $manager = User::factory()->manager()->create(['outlet_id' => 1]);
        $barista = User::factory()->barista()->create(['outlet_id' => 1]);
        $hr = app(WorkforceService::class);
        $dept = $hr->createDepartment('Bar');
        $employee = $hr->enroll($barista, $dept, '10.00', '2.00', ['title' => 'Barista']);

        $overnight = $hr->schedule(
            $employee,
            Carbon::parse('2026-01-01 22:00:00'),
            Carbon::parse('2026-01-02 06:00:00'),
        );
        $this->assertSame(8.0, round($overnight->starts_at->diffInMinutes($overnight->ends_at) / 60, 1));

        try {
            $hr->schedule(
                $employee,
                Carbon::parse('2026-01-02 05:00:00'),
                Carbon::parse('2026-01-02 10:00:00'),
            );
            $this->fail('Overlapping roster must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('shift', $exception->errors());
        }

        Carbon::setTestNow('2026-01-01 22:00:00');
        $punch = $hr->clockIn($employee, $overnight);
        $hr->addBreak($punch, 30);
        Carbon::setTestNow('2026-01-02 07:00:00');
        $closed = $hr->clockOut($punch->fresh());
        $this->assertSame('8.50', $hr->workedHours($closed));
        $this->assertSame('0.50', $hr->overtimeHours($closed, $overnight));

        $missed = HrAttendance::query()->create([
            'outlet_id' => 1,
            'hr_employee_id' => $employee->id,
            'status' => 'open',
        ]);
        try {
            $hr->clockOut($missed);
            $this->fail('Missed punch must not close.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('attendance', $exception->errors());
        }
        $hr->requestCorrection($missed, [
            'clock_in_at' => '2026-01-03 09:00:00',
            'clock_out_at' => '2026-01-03 17:00:00',
            'break_minutes' => 0,
        ]);
        try {
            $hr->approveCorrection($missed->fresh(), $barista);
            $this->fail('Staff cannot approve corrections.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        $approved = $hr->approveCorrection($missed->fresh(), $manager);
        $this->assertSame('closed', $approved->status);

        try {
            $hr->requestLeave($employee->fresh(), '2026-01-10', '2026-01-13', '3.00');
            $this->fail('Leave over balance must fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('leave', $exception->errors());
        }
        $leave = $hr->requestLeave($employee->fresh(), '2026-01-10', '2026-01-10', '1.00', 'Personal');
        $hr->approveLeave($leave, $manager);
        $this->assertSame('1.00', (string) $employee->fresh()->leave_balance);
        $hr->addHoliday('2026-01-26', 'Republic Day');
    }

    public function test_payroll_gl_tasks_privacy_and_self_service(): void
    {
        Carbon::setTestNow('2026-02-01 09:00:00');
        $owner = User::factory()->owner()->create(['outlet_id' => 1]);
        $barista = User::factory()->barista()->create(['outlet_id' => 1]);
        $waiter = User::factory()->waiter()->create(['outlet_id' => 1]);
        $hr = app(WorkforceService::class);
        $pay = app(PayrollService::class);
        $dept = $hr->createDepartment('Floor');
        $employee = $hr->enroll($barista, $dept, '10.00', '5.00');
        $shift = $hr->schedule($employee, Carbon::parse('2026-02-01 09:00:00'), Carbon::parse('2026-02-01 17:00:00'));
        $punch = $hr->clockIn($employee, $shift);
        Carbon::setTestNow('2026-02-01 17:00:00');
        $hr->clockOut($punch->fresh());

        $pay->setRule('employee_pf_percent', ['value' => '10.00']);
        $pay->setRule('overtime_multiplier', ['value' => '1.50']);
        $period = $pay->openPeriod('2026-02-01', '2026-02-28');
        $slip = $pay->draftPayslip($period, $employee, '5.00', '1.00');
        $this->assertSame('85.00', (string) $slip->gross);
        $this->assertSame('75.50', (string) $slip->net);
        $this->assertSame('10.00', $slip->snapshot['statutory']['employee_pf_percent']);

        try {
            $pay->approve($slip, $waiter);
            $this->fail('Waiter must not approve payroll.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $first = $pay->approve($slip, $owner);
        $again = $pay->approve($first, $owner);
        $this->assertTrue($first->is($again));
        $this->assertSame(1, JournalEntry::query()->where('idempotency_key', $slip->idempotency_key)->count());
        $recorded = $pay->recordPayment($again);
        $this->assertSame('recorded', $recorded->payment_status);

        $expense = $pay->submitExpense($employee, 'reimbursement', '12.50', 'Milk run', 'exp-1');
        $this->assertTrue($expense->is($pay->submitExpense($employee, 'reimbursement', '12.50', 'Milk run', 'exp-1')));
        $pay->approveExpense($expense, $owner);

        $task = app(WorkforceTaskService::class)->create('Open cafe', ['Lights', 'Till']);
        app(WorkforceTaskService::class)->completeItem($task->items()->first());
        $progress = app(WorkforceTaskService::class)->progress($task);
        $this->assertSame(1, $progress['done']);

        $kpis = app(WorkforceReportingService::class)->kpis();
        $this->assertSame(1, $kpis['headcount']);
        $this->assertSame('8.00', $kpis['hours']);

        $this->actingAs($owner, 'admin')->get(route('administrator.workforce.index'))->assertOk()->assertSee('Workforce');
        $this->actingAs($waiter, 'admin')->get(route('administrator.workforce.index'))->assertForbidden();
        $this->actingAs($barista, 'admin')->get(route('workforce.me'))->assertOk()->assertSee($employee->employee_number);
        $this->actingAs($waiter, 'admin')->get(route('workforce.me'))->assertOk()->assertSee('No employee profile');

        $away = app(TenantServiceInterface::class)->onboard([
            'name' => 'Other Cafe Wave9',
            'slug' => 'other-cafe-wave9',
            'owner_name' => 'Other Owner',
            'owner_email' => 'other-wave9@example.test',
            'owner_password' => 'password',
        ]);
        app(TenantContext::class)->set((int) $away['tenant']->id, (int) $away['outlet']->id);
        $this->assertSame(0, HrEmployee::query()->count());
        $this->assertSame(0, HrPayslip::query()->count());
        app(TenantContext::class)->useDefault();
        $this->assertSame(1, Tenant::query()->where('id', 1)->count());
    }

    public function test_wave9_migration_rolls_back(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('hr_employees'));
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('hr_payslips'));
        $this->assertTrue(Schema::hasTable('hr_tasks'));
    }
}
