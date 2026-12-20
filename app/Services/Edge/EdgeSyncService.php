<?php

namespace App\Services\Edge;

use App\Enums\PaymentMethod;
use App\Models\EdgeDevice;
use App\Models\EdgeEvent;
use App\Models\EdgeInbox;
use App\Models\EdgeNode;
use App\Models\EdgeOutbox;
use App\Models\EdgeStockAllocation;
use App\Models\EdgeSyncReceipt;
use App\Models\Order;
use App\Models\RegisteredDevice;
use App\Models\User;
use App\Services\Payment\PaymentServiceInterface;
use App\Services\Pos\PosBillingServiceInterface;
use App\Services\Print\PrintJobService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EdgeSyncService
{
    public function __construct(
        private PosBillingServiceInterface $pos,
        private PaymentServiceInterface $payments,
        private PrintJobService $prints,
        private EdgeCatalogService $catalog,
        private EdgeNodeService $nodes,
    ) {}

    /**
     * @return array<string, int>
     */
    public function sync(EdgeNode $node, ?int $limit = null): array
    {
        $this->applyInbox($node);

        $stats = ['applied' => 0, 'duplicates' => 0, 'conflicts' => 0, 'rejected' => 0, 'retried' => 0];
        $query = EdgeOutbox::query()
            ->where('edge_node_id', $node->id)
            ->where('status', 'pending')
            ->orderBy('id');
        if ($limit !== null) {
            $query->limit($limit);
        }

        foreach ($query->get() as $outbox) {
            $event = EdgeEvent::query()->find($outbox->edge_event_id);
            if ($event === null) {
                continue;
            }
            if ($event->depends_on !== null) {
                $parent = EdgeSyncReceipt::query()->where('event_id', $event->depends_on)->first();
                if ($parent === null) {
                    $outbox->forceFill([
                        'attempts' => $outbox->attempts + 1,
                        'last_error' => 'Waiting for dependency',
                        'next_retry_at' => now()->addSeconds(5),
                    ])->save();
                    $stats['retried']++;

                    continue;
                }
            }

            $already = EdgeSyncReceipt::query()->where('event_id', $event->event_id)->exists();
            $receipt = $this->applyEvent($node, $event);
            if ($already) {
                $stats['duplicates']++;
            } else {
                $key = match ($receipt->result) {
                    'applied' => 'applied',
                    'duplicate' => 'duplicates',
                    'conflict' => 'conflicts',
                    default => 'rejected',
                };
                $stats[$key]++;
            }
            $outbox->forceFill([
                'status' => 'acked',
                'attempts' => $outbox->attempts + 1,
            ])->save();
            $event->forceFill(['status' => $receipt->result === 'applied' ? 'acked' : $receipt->result])->save();
        }

        $node->forceFill(['last_sync_at' => now()])->save();

        return $stats;
    }

    public function applyInbox(EdgeNode $node): void
    {
        $messages = EdgeInbox::query()
            ->where('edge_node_id', $node->id)
            ->whereNull('applied_at')
            ->orderBy('id')
            ->get();

        foreach ($messages as $message) {
            if ($message->kind === 'revoke_device') {
                $device = EdgeDevice::query()->find($message->payload['edge_device_id'] ?? 0);
                if ($device !== null) {
                    $this->nodes->revokeDevice($device);
                }
            }
            if ($message->kind === 'expire_permissions') {
                EdgeDevice::query()->whereKey($message->payload['edge_device_id'] ?? 0)
                    ->update(['permission_expires_at' => now()->subMinute()]);
            }
            if ($message->kind === 'catalog') {
                $this->catalog->refresh($node, $message->payload['available_qty'] ?? []);
            }
            if ($message->kind === 'cloud_sale') {
                $this->catalog->markCloudTaken(
                    $node,
                    (int) ($message->payload['product_variant_id'] ?? 0),
                );
            }
            $message->forceFill(['applied_at' => now()])->save();
        }
    }

    private function applyEvent(EdgeNode $node, EdgeEvent $event): EdgeSyncReceipt
    {
        $existing = EdgeSyncReceipt::query()->where('event_id', $event->event_id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $orderByClient = Order::query()->where('client_event_id', $event->event_id)->first();
        if ($orderByClient !== null) {
            return $this->receipt($node, $event, 'duplicate', $orderByClient);
        }

        if ($event->type !== 'pos.cash_sale') {
            return $this->receipt($node, $event, 'rejected');
        }

        $actor = User::query()->findOrFail((int) $event->payload['actor_id']);
        $items = $event->payload['items'] ?? [];
        $conflict = false;

        foreach ($items as $item) {
            if ($this->catalog->cloudTook($node, (int) $item['product_variant_id'])) {
                $conflict = true;
            }
        }

        try {
            $order = $this->pos->createTicket($actor, [
                'mode' => 'walk_in',
                'items' => collect($items)->map(fn (array $item): array => [
                    'product_variant_id' => $item['product_variant_id'],
                    'quantity' => $item['quantity'],
                ])->all(),
                'payment_method' => PaymentMethod::Cash->apiKey(),
            ]);
        } catch (ValidationException $exception) {
            return $this->receipt($node, $event, 'rejected', null, ['error' => $exception->getMessage()]);
        }

        $order->forceFill([
            'client_event_id' => $event->event_id,
            'outlet_id' => $node->outlet_id,
        ])->save();

        $this->payments->captureTender($order->fresh() ?? $order, $actor, [
            'method' => PaymentMethod::Cash->apiKey(),
            'amount' => (string) ($order->fresh()?->total_amount ?? $event->payload['total']),
            'idempotency_key' => 'edge-pay-'.$event->event_id,
        ]);

        $device = null;
        if ($event->edge_device_id !== null) {
            $edgeDevice = EdgeDevice::query()->find($event->edge_device_id);
            $device = $edgeDevice !== null
                ? RegisteredDevice::query()->find($edgeDevice->registered_device_id)
                : null;
        }

        $this->prints->enqueue(
            'kot',
            ['invoice' => $event->payload['invoice_number'] ?? null, 'event_id' => $event->event_id],
            $device,
            $actor,
            'edge-print-'.$event->event_id,
        );

        EdgeStockAllocation::query()
            ->where('edge_event_id', $event->id)
            ->where('status', 'reserved')
            ->update(['status' => $conflict ? 'conflict' : 'consumed']);

        return $this->receipt($node, $event, $conflict ? 'conflict' : 'applied', $order->fresh());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function receipt(EdgeNode $node, EdgeEvent $event, string $result, ?Order $order = null, array $payload = []): EdgeSyncReceipt
    {
        return DB::transaction(function () use ($node, $event, $result, $order, $payload): EdgeSyncReceipt {
            $found = EdgeSyncReceipt::query()->where('event_id', $event->event_id)->lockForUpdate()->first();
            if ($found !== null) {
                return $found;
            }

            return EdgeSyncReceipt::query()->create([
                'edge_node_id' => $node->id,
                'event_id' => $event->event_id,
                'result' => $result,
                'order_id' => $order?->id,
                'payload' => $payload,
                'applied_at' => now(),
            ]);
        });
    }
}
