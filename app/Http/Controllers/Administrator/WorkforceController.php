<?php

namespace App\Http\Controllers\Administrator;

use App\Http\Controllers\Controller;
use App\Models\HrPayslip;
use App\Services\Workforce\WorkforceReportingService;
use Illuminate\Contracts\View\View;

class WorkforceController extends Controller
{
    public function __construct(private WorkforceReportingService $reports) {}

    public function index(): View
    {
        abort_unless(request()->user('admin')?->hasPermission('hr.manage'), 403);

        return view('administrator.workforce.index', [
            'kpis' => $this->reports->kpis(),
            'payslips' => HrPayslip::query()->latest()->limit(20)->get(),
        ]);
    }
}
