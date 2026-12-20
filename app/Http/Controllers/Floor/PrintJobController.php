<?php

namespace App\Http\Controllers\Floor;

use App\Http\Controllers\Controller;
use App\Models\PrintJob;
use App\Services\Print\PrintJobService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PrintJobController extends Controller
{
    public function __construct(private PrintJobService $jobs) {}

    public function retry(PrintJob $printJob): RedirectResponse
    {
        abort_unless(request()->user('admin')?->hasPermission('devices.manage'), 403);
        $this->jobs->retry($printJob);

        return back();
    }

    public function reprint(Request $request, PrintJob $printJob): RedirectResponse
    {
        abort_unless($request->user('admin')?->hasPermission('devices.manage'), 403);
        $this->jobs->reprint($printJob, $request->user('admin'));

        return back();
    }
}
