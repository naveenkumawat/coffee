<?php

namespace App\Http\Controllers\Floor;

use App\Enums\PreparationStation;
use App\Http\Controllers\Controller;
use App\Models\OrderPreparation;
use App\Services\OrderPreparation\OrderPreparationServiceInterface;
use App\Services\Reporting\OperationalPerformanceReportingServiceInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class KdsController extends Controller
{
    public function __construct(
        private OrderPreparationServiceInterface $preparations,
        private OperationalPerformanceReportingServiceInterface $ops,
    ) {}

    public function show(string $station): View
    {
        $prepStation = $this->station($station);
        abort_unless(request()->user('admin')?->canPrepareStation($prepStation), 403);

        return view('floor.kds', [
            'station' => $prepStation,
            'tickets' => $this->preparations->queueForStation($prepStation),
            'analytics' => $this->ops->buildStationQueueContext($prepStation->value),
        ]);
    }

    public function queue(string $station): JsonResponse
    {
        $prepStation = $this->station($station);
        abort_unless(request()->user('admin')?->canPrepareStation($prepStation), 403);

        return response()->json([
            'data' => $this->preparations->queueForStation($prepStation)->map(fn (OrderPreparation $ticket): array => [
                'id' => $ticket->id,
                'status' => $ticket->status?->value,
                'priority' => $ticket->priority,
                'order_number' => $ticket->order?->order_number,
                'bumped_at' => $ticket->bumped_at?->toIso8601String(),
                'delayed_alert_at' => $ticket->delayed_alert_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function bump(Request $request, OrderPreparation $orderPreparation): RedirectResponse
    {
        $this->preparations->bump($orderPreparation, $request->user('admin'));

        return back();
    }

    public function recall(Request $request, OrderPreparation $orderPreparation): RedirectResponse
    {
        $this->preparations->recall($orderPreparation, $request->user('admin'));

        return back();
    }

    public function delay(Request $request, OrderPreparation $orderPreparation): RedirectResponse
    {
        $this->preparations->markDelayed($orderPreparation, $request->user('admin'));

        return back();
    }

    protected function station(string $station): PreparationStation
    {
        return match ($station) {
            'bar' => PreparationStation::Bar,
            'kitchen' => PreparationStation::Kitchen,
            default => abort(404),
        };
    }
}
