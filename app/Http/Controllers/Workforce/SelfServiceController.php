<?php

namespace App\Http\Controllers\Workforce;

use App\Http\Controllers\Controller;
use App\Models\HrPayslip;
use App\Services\Workforce\WorkforceService;
use Illuminate\Contracts\View\View;

class SelfServiceController extends Controller
{
    public function __construct(private WorkforceService $workforce) {}

    public function show(): View
    {
        $user = request()->user('admin');
        abort_unless($user?->hasPermission('hr.self'), 403);
        $employee = $this->workforce->employeeFor($user);

        return view('workforce.me', [
            'employee' => $employee,
            'payslips' => $employee === null
                ? collect()
                : HrPayslip::query()->where('hr_employee_id', $employee->id)->latest()->get(),
        ]);
    }
}
