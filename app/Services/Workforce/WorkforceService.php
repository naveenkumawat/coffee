<?php

namespace App\Services\Workforce;

use App\Models\AuditEvent;
use App\Models\HrAttendance;
use App\Models\HrDepartment;
use App\Models\HrEmployee;
use App\Models\HrHoliday;
use App\Models\HrLeaveRequest;
use App\Models\HrShift;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class WorkforceService
{
    public function createDepartment(string $name, ?int $outletId = null): HrDepartment
    {
        return HrDepartment::query()->create([
            'name' => $name,
            'outlet_id' => $outletId,
        ]);
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    public function enroll(User $user, HrDepartment $department, string $hourlyRate, string $leaveBalance = '0.00', array $profile = []): HrEmployee
    {
        return HrEmployee::query()->create([
            'user_id' => $user->id,
            'outlet_id' => $user->outlet_id,
            'hr_department_id' => $department->id,
            'employee_number' => 'E'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT),
            'hourly_rate' => $hourlyRate,
            'leave_balance' => $leaveBalance,
            'profile' => $profile,
        ]);
    }

    public function schedule(HrEmployee $employee, \DateTimeInterface $starts, \DateTimeInterface $ends): HrShift
    {
        if ($ends <= $starts) {
            throw ValidationException::withMessages(['shift' => 'Shift end must be after start (use next-day end for overnight).']);
        }

        $overlap = HrShift::query()
            ->where('hr_employee_id', $employee->id)
            ->where('starts_at', '<', $ends)
            ->where('ends_at', '>', $starts)
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['shift' => 'Roster overlap is not allowed.']);
        }

        return HrShift::query()->create([
            'outlet_id' => $employee->outlet_id,
            'hr_employee_id' => $employee->id,
            'starts_at' => $starts,
            'ends_at' => $ends,
        ]);
    }

    public function clockIn(HrEmployee $employee, ?HrShift $shift = null): HrAttendance
    {
        $open = HrAttendance::query()
            ->where('hr_employee_id', $employee->id)
            ->where('status', 'open')
            ->exists();
        if ($open) {
            throw ValidationException::withMessages(['attendance' => 'Already clocked in.']);
        }

        $row = HrAttendance::query()->create([
            'outlet_id' => $employee->outlet_id,
            'hr_employee_id' => $employee->id,
            'hr_shift_id' => $shift?->id,
            'clock_in_at' => now(),
            'status' => 'open',
        ]);

        AuditEvent::query()->create([
            'actor_type' => User::class,
            'actor_id' => $employee->user_id,
            'action' => 'hr.clock_in',
            'subject_type' => HrAttendance::class,
            'subject_id' => $row->id,
            'payload' => [],
        ]);

        return $row;
    }

    public function addBreak(HrAttendance $attendance, int $minutes): HrAttendance
    {
        if ($attendance->status !== 'open') {
            throw ValidationException::withMessages(['attendance' => 'Breaks require an open punch.']);
        }
        $attendance->forceFill(['break_minutes' => $attendance->break_minutes + $minutes])->save();

        return $attendance->fresh() ?? $attendance;
    }

    public function clockOut(HrAttendance $attendance): HrAttendance
    {
        if ($attendance->clock_in_at === null || $attendance->status !== 'open') {
            throw ValidationException::withMessages(['attendance' => 'Missed clock-in; submit a correction.']);
        }
        $attendance->forceFill([
            'clock_out_at' => now(),
            'status' => 'closed',
        ])->save();

        return $attendance->fresh() ?? $attendance;
    }

    /**
     * @param  array{clock_in_at?: string, clock_out_at?: string, break_minutes?: int}  $times
     */
    public function requestCorrection(HrAttendance $attendance, array $times): HrAttendance
    {
        $attendance->forceFill([
            'status' => 'pending_correction',
            'correction' => $times,
        ])->save();

        return $attendance->fresh() ?? $attendance;
    }

    public function approveCorrection(HrAttendance $attendance, User $actor): HrAttendance
    {
        if (! $actor->hasPermission('hr.manage')) {
            throw ValidationException::withMessages(['attendance' => 'Only managers may approve punch corrections.']);
        }
        if ($attendance->status !== 'pending_correction') {
            throw ValidationException::withMessages(['attendance' => 'No pending correction.']);
        }
        $payload = $attendance->correction ?? [];
        $attendance->forceFill([
            'clock_in_at' => $payload['clock_in_at'] ?? $attendance->clock_in_at,
            'clock_out_at' => $payload['clock_out_at'] ?? $attendance->clock_out_at,
            'break_minutes' => $payload['break_minutes'] ?? $attendance->break_minutes,
            'status' => 'closed',
        ])->save();
        AuditEvent::query()->create([
            'actor_type' => User::class,
            'actor_id' => $actor->id,
            'action' => 'hr.correction.approved',
            'subject_type' => HrAttendance::class,
            'subject_id' => $attendance->id,
            'payload' => $payload,
        ]);

        return $attendance->fresh() ?? $attendance;
    }

    public function requestLeave(HrEmployee $employee, string $starts, string $ends, string $days, string $reason = ''): HrLeaveRequest
    {
        if (bccomp($days, $employee->leave_balance, 2) > 0) {
            throw ValidationException::withMessages(['leave' => 'Insufficient leave balance.']);
        }

        return HrLeaveRequest::query()->create([
            'hr_employee_id' => $employee->id,
            'starts_on' => $starts,
            'ends_on' => $ends,
            'days' => $days,
            'reason' => $reason,
            'status' => 'pending',
        ]);
    }

    public function approveLeave(HrLeaveRequest $leave, User $actor): HrLeaveRequest
    {
        if (! $actor->hasPermission('hr.manage')) {
            throw ValidationException::withMessages(['leave' => 'Only managers may approve leave.']);
        }
        $employee = HrEmployee::query()->findOrFail($leave->hr_employee_id);
        if (bccomp($leave->days, $employee->leave_balance, 2) > 0) {
            throw ValidationException::withMessages(['leave' => 'Insufficient leave balance.']);
        }
        $employee->forceFill([
            'leave_balance' => bcsub((string) $employee->leave_balance, (string) $leave->days, 2),
        ])->save();
        $leave->forceFill(['status' => 'approved'])->save();

        return $leave->fresh() ?? $leave;
    }

    public function addHoliday(string $date, string $name): HrHoliday
    {
        return HrHoliday::query()->create([
            'observed_on' => $date,
            'name' => $name,
        ]);
    }

    public function workedHours(HrAttendance $attendance): string
    {
        if ($attendance->clock_in_at === null || $attendance->clock_out_at === null) {
            return '0.00';
        }
        $minutes = $attendance->clock_in_at->diffInMinutes($attendance->clock_out_at) - $attendance->break_minutes;

        return number_format(max($minutes, 0) / 60, 2, '.', '');
    }

    public function overtimeHours(HrAttendance $attendance, ?HrShift $shift): string
    {
        $worked = $this->workedHours($attendance);
        $scheduled = '8.00';
        if ($shift !== null) {
            $scheduled = number_format($shift->starts_at->diffInMinutes($shift->ends_at) / 60, 2, '.', '');
        }
        $over = bcsub($worked, $scheduled, 2);

        return bccomp($over, '0', 2) > 0 ? $over : '0.00';
    }

    public function employeeFor(User $user): ?HrEmployee
    {
        return HrEmployee::query()->where('user_id', $user->id)->first();
    }
}
