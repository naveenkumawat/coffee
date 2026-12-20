<?php

namespace App\Http\Controllers\Edge;

use App\Http\Controllers\Controller;
use App\Models\EdgeDevice;
use App\Models\EdgeNode;
use App\Models\User;
use App\Services\Edge\EdgeCatalogService;
use App\Services\Edge\EdgeNodeService;
use App\Services\Edge\EdgePosService;
use App\Services\Edge\EdgeSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EdgeApiController extends Controller
{
    public function __construct(
        private EdgeNodeService $nodes,
        private EdgeCatalogService $catalog,
        private EdgePosService $pos,
        private EdgeSyncService $sync,
    ) {}

    public function catalog(Request $request): JsonResponse
    {
        [$node] = $this->device($request);

        return response()->json($this->catalog->current($node)?->payload ?? []);
    }

    public function sale(Request $request): JsonResponse
    {
        [$node, $device] = $this->device($request);
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'method' => ['required', 'string'],
            'event_id' => ['nullable', 'uuid'],
            'actor_id' => ['required', 'integer'],
        ]);
        $actor = User::query()->findOrFail((int) $validated['actor_id']);
        $event = $this->pos->recordCashSale(
            $node,
            $device,
            $actor,
            $validated['items'],
            $validated['method'],
            $validated['event_id'] ?? null,
        );

        return response()->json(['event_id' => $event->event_id, 'seq' => $event->seq], 201);
    }

    public function tokens(Request $request): JsonResponse
    {
        [$node] = $this->device($request);

        return response()->json(['data' => $this->pos->localTokens($node)]);
    }

    public function kds(Request $request): JsonResponse
    {
        [$node] = $this->device($request);

        return response()->json(['data' => $this->pos->localKds($node)]);
    }

    public function sync(Request $request): JsonResponse
    {
        [$node] = $this->device($request);
        $this->nodes->reconnect($node);

        return response()->json($this->sync->sync($node));
    }

    public function dashboard(Request $request): JsonResponse
    {
        [$node] = $this->device($request);

        return response()->json($this->nodes->dashboard($node));
    }

    /**
     * @return array{0: EdgeNode, 1: EdgeDevice}
     */
    private function device(Request $request): array
    {
        $hash = hash('sha256', (string) $request->header('X-Device-Token', ''));
        $device = EdgeDevice::query()->where('token_hash', $hash)->first();
        abort_if($device === null, 401, 'Device token is missing or revoked.');
        $node = EdgeNode::query()->findOrFail($device->edge_node_id);
        $device = $this->nodes->authorize($node, (string) $request->header('X-Device-Token', ''));

        return [$node, $device];
    }
}
