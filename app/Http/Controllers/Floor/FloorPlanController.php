<?php

namespace App\Http\Controllers\Floor;

use App\Http\Controllers\Controller;
use App\Models\DiningArea;
use App\Models\TableReservation;
use App\Models\WaitlistEntry;
use App\Services\Dining\DiningSessionServiceInterface;
use App\Services\Reporting\OperationalPerformanceReportingServiceInterface;
use Illuminate\Contracts\View\View;

class FloorPlanController extends Controller
{
    public function __construct(
        private DiningSessionServiceInterface $dining,
        private OperationalPerformanceReportingServiceInterface $ops,
    ) {}

    public function __invoke(): View
    {
        abort_unless(request()->user('admin')?->canOperateDining(), 403);

        return view('floor.plan', [
            'areas' => DiningArea::query()->with('tables')->orderBy('sort_order')->get(),
            'tables' => $this->dining->tableOperationalStatesForWaiter(),
            'reservations' => TableReservation::query()->where('status', 'booked')->orderBy('starts_at')->limit(20)->get(),
            'waitlist' => WaitlistEntry::query()->where('status', 'waiting')->orderBy('queued_at')->get(),
            'ops' => $this->ops->buildOperatorOverview(),
        ]);
    }
}
