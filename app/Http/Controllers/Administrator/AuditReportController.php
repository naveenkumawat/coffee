<?php

namespace App\Http\Controllers\Administrator;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use Illuminate\Contracts\View\View;

class AuditReportController extends Controller
{
    public function index(): View
    {
        abort_unless(request()->user('admin')?->hasPermission('reports.audit'), 403);

        return view('administrator.reports.audit.index', [
            'events' => AuditEvent::query()->latest()->paginate(50),
        ]);
    }
}
