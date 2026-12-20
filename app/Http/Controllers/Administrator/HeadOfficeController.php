<?php

namespace App\Http\Controllers\Administrator;

use App\Http\Controllers\Controller;
use App\Services\Reporting\ConsolidatedReportingService;
use App\Services\Tenant\HeadOfficeService;
use Illuminate\Contracts\View\View;

class HeadOfficeController extends Controller
{
    public function __construct(
        private HeadOfficeService $headOffice,
        private ConsolidatedReportingService $reports,
    ) {}

    public function index(): View
    {
        abort_unless(request()->user('admin')?->canManageWebsiteSettings(), 403);

        return view('administrator.head-office.index', [
            'kpis' => $this->headOffice->kpis(),
        ]);
    }
}
