<?php

namespace App\Http\Controllers\Api\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\IntegrationConnection;
use App\Services\Aggregator\AggregatorInboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AggregatorWebhookController extends Controller
{
    public function __construct(private AggregatorInboxService $inbox) {}

    public function simulated(Request $request): JsonResponse
    {
        $connection = IntegrationConnection::query()
            ->where('provider', 'simulated_aggregator')
            ->where('kind', 'orders')
            ->where('status', 'active')
            ->first();

        if ($connection === null) {
            return response()->json(['ok' => false, 'error' => 'not_configured'], 404);
        }

        $raw = $request->getContent();
        $signature = (string) $request->header('X-Simulated-Signature', '');

        try {
            $order = $this->inbox->ingest($connection, $raw, $signature, $request->all());
        } catch (ValidationException $exception) {
            return response()->json(['ok' => false, 'errors' => $exception->errors()], 400);
        }

        return response()->json([
            'ok' => true,
            'id' => $order->getKey(),
            'status' => $order->status,
            'duplicate' => $order->wasRecentlyCreated === false,
        ]);
    }
}
