<?php

namespace App\Services\Edge;

use App\Enums\PaymentMethod;
use App\Models\EdgeDevice;
use App\Models\EdgeEvent;
use App\Models\EdgeInvoiceSequence;
use App\Models\EdgeNode;
use App\Models\EdgeOutbox;
use App\Models\EdgeStockAllocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EdgePosService
{
    public function __construct(private EdgeCatalogService $catalog) {}

    /**
     * @param  list<array{product_variant_id: int, quantity: int}>  $items
     */
    public function recordCashSale(
        EdgeNode $node,
        EdgeDevice $device,
        User $actor,
        array $items,
        string $method,
        ?string $eventId = null,
        ?string $dependsOn = null,
    ): EdgeEvent {
        if (! $node->isOffline()) {
            throw ValidationException::withMessages(['node' => 'Use cloud POS while the outlet is online.']);
        }
        if (! $node->acceptsOfflineSales()) {
            throw ValidationException::withMessages(['node' => 'Offline billing window has expired.']);
        }
        if (! $device->isUsable() || ! $device->allows('pos.bill') || ! $device->allows('pos.tender')) {
            throw ValidationException::withMessages(['device' => 'Device cannot bill or tender while offline.']);
        }
        if (! $actor->hasPermission('pos.bill') || ! $actor->hasPermission('pos.tender')) {
            throw ValidationException::withMessages(['staff' => 'Staff permissions do not allow offline billing.']);
        }
        if ($method !== PaymentMethod::Cash->apiKey()) {
            throw ValidationException::withMessages(['method' => 'Cash-only settlement is allowed while offline.']);
        }

        $eventId ??= (string) Str::uuid();
        $existing = EdgeEvent::query()->where('event_id', $eventId)->first();
        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($node, $device, $actor, $items, $eventId, $dependsOn): EdgeEvent {
            $locked = EdgeNode::query()->whereKey($node->id)->lockForUpdate()->firstOrFail();
            $priced = [];
            $total = '0.00';
            foreach ($items as $item) {
                $variantId = (int) $item['product_variant_id'];
                $qty = (int) $item['quantity'];
                $cached = $this->catalog->variant($locked, $variantId);
                if ($cached === null) {
                    throw ValidationException::withMessages(['items' => 'Cached catalog does not include this variant.']);
                }
                if (! $this->catalog->decrement($locked, $variantId, $qty)) {
                    throw ValidationException::withMessages(['stock' => 'Insufficient cached stock for offline allocation.']);
                }
                $line = bcmul($cached['price'], (string) $qty, 2);
                $total = bcadd($total, $line, 2);
                $priced[] = [
                    'product_variant_id' => $variantId,
                    'quantity' => $qty,
                    'price' => $cached['price'],
                ];
            }

            $invoice = $this->nextInvoice($locked);
            $seq = (int) $locked->next_seq;
            $locked->forceFill(['next_seq' => $seq + 1])->save();

            $event = EdgeEvent::query()->create([
                'outlet_id' => $locked->outlet_id,
                'edge_node_id' => $locked->id,
                'edge_device_id' => $device->id,
                'event_id' => $eventId,
                'depends_on' => $dependsOn,
                'seq' => $seq,
                'type' => 'pos.cash_sale',
                'payload' => [
                    'actor_id' => $actor->id,
                    'items' => $priced,
                    'total' => $total,
                    'invoice_number' => $invoice,
                    'payment_method' => PaymentMethod::Cash->apiKey(),
                    'token' => substr($invoice, -4),
                ],
                'occurred_at' => now(),
                'status' => 'pending',
            ]);

            foreach ($priced as $row) {
                EdgeStockAllocation::query()->create([
                    'outlet_id' => $locked->outlet_id,
                    'edge_node_id' => $locked->id,
                    'edge_event_id' => $event->id,
                    'product_variant_id' => $row['product_variant_id'],
                    'quantity' => $row['quantity'],
                    'consume_key' => 'edge-stock-'.$event->event_id.'-'.$row['product_variant_id'],
                    'status' => 'reserved',
                ]);
            }

            EdgeOutbox::query()->create([
                'edge_node_id' => $locked->id,
                'edge_event_id' => $event->id,
                'status' => 'pending',
                'attempts' => 0,
            ]);

            return $event;
        });
    }

    public function rejectRefund(): never
    {
        throw ValidationException::withMessages([
            'payment' => 'Offline PSP refunds are not allowed.',
        ]);
    }

    /**
     * @return list<array{token: string, invoice: string, status: string}>
     */
    public function localTokens(EdgeNode $node): array
    {
        return EdgeEvent::query()
            ->where('edge_node_id', $node->id)
            ->where('type', 'pos.cash_sale')
            ->orderByDesc('seq')
            ->limit(40)
            ->get()
            ->map(fn (EdgeEvent $event): array => [
                'token' => (string) ($event->payload['token'] ?? ''),
                'invoice' => (string) ($event->payload['invoice_number'] ?? ''),
                'status' => $event->status,
            ])
            ->all();
    }

    /**
     * @return list<array{event_id: string, items: mixed}>
     */
    public function localKds(EdgeNode $node): array
    {
        return EdgeEvent::query()
            ->where('edge_node_id', $node->id)
            ->where('type', 'pos.cash_sale')
            ->where('status', 'pending')
            ->orderBy('seq')
            ->get()
            ->map(fn (EdgeEvent $event): array => [
                'event_id' => $event->event_id,
                'items' => $event->payload['items'] ?? [],
            ])
            ->all();
    }

    private function nextInvoice(EdgeNode $node): string
    {
        $row = EdgeInvoiceSequence::query()->where('edge_node_id', $node->id)->lockForUpdate()->first();
        if ($row === null) {
            $row = EdgeInvoiceSequence::query()->create([
                'edge_node_id' => $node->id,
                'last_number' => 0,
            ]);
            $row = EdgeInvoiceSequence::query()->whereKey($row->id)->lockForUpdate()->firstOrFail();
        }
        $next = $row->last_number + 1;
        $row->forceFill(['last_number' => $next])->save();

        return sprintf('EDGE-%d-%04d', $node->id, $next);
    }
}
