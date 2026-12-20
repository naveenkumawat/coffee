<?php

namespace App\Http\Controllers\Workforce;

use App\Http\Controllers\Controller;
use App\Models\HrAttendance;
use App\Models\HrPayslip;
use App\Services\Workforce\WorkforceService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SelfServiceController extends Controller
{
    public function __construct(private WorkforceService $workforce) {}

    public function show(): View
    {
        $user = request()->user('admin');
        abort_unless($user?->hasPermission('hr.self'), 403);
        $employee = $this->workforce->employeeFor($user);
        $open = $employee === null
            ? null
            : HrAttendance::query()->where('hr_employee_id', $employee->id)->where('status', 'open')->first();

        return view('workforce.me', [
            'employee' => $employee,
            'open' => $open,
            'payslips' => $employee === null
                ? collect()
                : HrPayslip::query()->where('hr_employee_id', $employee->id)->latest()->get(),
            'status' => session('status'),
            'error' => session('error'),
        ]);
    }

    public function clock(Request $request): RedirectResponse
    {
        $user = $request->user('admin');
        abort_unless($user?->hasPermission('hr.self'), 403);
        $employee = $this->workforce->employeeFor($user);
        abort_if($employee === null, 404, 'No employee profile.');
        $action = (string) $request->validate(['action' => ['required', 'in:in,out']])['action'];
        try {
            if ($action === 'in') {
                $this->workforce->clockIn($employee);
            } else {
                $open = HrAttendance::query()->where('hr_employee_id', $employee->id)->where('status', 'open')->firstOrFail();
                $this->workforce->clockOut($open);
            }
        } catch (ValidationException $exception) {
            return back()->with('error', collect($exception->errors())->flatten()->first());
        }

        return back()->with('status', 'Attendance updated.');
    }

    public function leave(Request $request): RedirectResponse
    {
        $user = $request->user('admin');
        abort_unless($user?->hasPermission('hr.self'), 403);
        $employee = $this->workforce->employeeFor($user);
        abort_if($employee === null, 404, 'No employee profile.');
        $data = $request->validate([
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'days' => ['required', 'numeric', 'min:0.5'],
        ]);
        try {
            $this->workforce->requestLeave($employee, $data['starts_on'], $data['ends_on'], number_format((float) $data['days'], 2, '.', ''));
        } catch (ValidationException $exception) {
            return back()->with('error', collect($exception->errors())->flatten()->first());
        }

        return back()->with('status', 'Leave requested.');
    }
}
