<?php

namespace App\Http\Controllers\Administrator;

use App\Http\Controllers\Controller;
use App\Services\Intelligence\MetricRegistry;
use App\Services\Reporting\NamedReportCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class NamedReportController extends Controller
{
    public function __construct(
        private NamedReportCatalog $catalog,
        private MetricRegistry $metrics,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user('admin')?->canManageWebsiteSettings(), 403);
        $code = (string) $request->query('code', 'R-SALES-01');
        $reports = NamedReportCatalog::all();
        $metric = $reports[$code]['metric'] ?? 'sales_total';
        $result = $this->metrics->get($metric);

        return view('administrator.reports.named.index', [
            'reports' => $reports,
            'code' => $code,
            'result' => $result,
            'empty' => $result === [],
        ]);
    }
}
