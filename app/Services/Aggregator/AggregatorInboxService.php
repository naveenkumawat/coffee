<?php

namespace App\Services\Aggregator;

use App\Enums\OrderFulfilmentMethod;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\AggregatorOrder;
use App\Models\IntegrationConnection;
use App\Models\Order;
use App\Models\User;
use App\Services\Integration\IntegrationRegistry;
use App\Services\Order\OrderServiceInterface;
use App\Transfers\Order\OrderStatusTransitionTransfer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AggregatorInboxService
{
    public function __construct(
        private IntegrationRegistry $registry,
        private OrderServiceInterface $orders,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function ingest(IntegrationConnection $connection, string $raw, string $signature, array $payload): AggregatorOrder
    {
        if (! $this->registry->verifySignature($connection, $raw, $signature)) {
            throw ValidationException::withMessages(['signature' => 'Invalid aggregator signature.']);
        }

        $partnerOrderId = (string) ($payload['partner_order_id'] ?? '');
        if ($partnerOrderId === '') {
            throw ValidationException::withMessages(['partner_order_id' => 'Partner order id is required.']);
        }

        return DB::transaction(function () use ($connection, $payload, $partnerOrderId): AggregatorOrder {
            $existing = AggregatorOrder::query()
                ->where('partner', $connection->provider)
                ->where('partner_order_id', $partnerOrderId)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $next = (string) ($payload['status'] ?? $existing->status);
                if ($existing->status === 'accepted' && $next === 'cancelled') {
                    $existing->forceFill(['status' => 'cancelled', 'payload' => $payload])->save();
                }

                return $existing->fresh() ?? $existing;
            }

            return AggregatorOrder::query()->create([
                'outlet_id' => $payload['outlet_id'] ?? 1,
                'partner' => $connection->provider,
                'partner_order_id' => $partnerOrderId,
                'status' => (string) ($payload['status'] ?? 'received'),
                'payout_amount' => number_format((float) ($payload['payout_amount'] ?? '0'), 2, '.', ''),
                'payload' => $payload,
            ]);
        });
    }

    public function accept(AggregatorOrder $inbox, User $actor): AggregatorOrder
    {
        if ($inbox->order_id) {
            return $inbox;
        }

        if ($inbox->status === 'cancelled') {
            throw ValidationException::withMessages(['status' => 'Cancelled aggregator orders cannot be accepted.']);
        }

        $customerId = $actor->hasRole('customer')
            ? $actor->id
            : User::factory()->customer()->create()->id;

        $order = Order::factory()->create([
            'customer_id' => $customerId,
            'status' => OrderStatus::Accepted,
            'payment_status' => PaymentStatus::Confirmed,
            'fulfilment_method' => OrderFulfilmentMethod::Delivery,
            'subtotal' => (string) $inbox->payout_amount,
            'taxable_amount' => (string) $inbox->payout_amount,
            'total_amount' => (string) $inbox->payout_amount,
            'payment_confirmed_at' => now(),
        ]);

        $inbox->forceFill([
            'order_id' => $order->getKey(),
            'status' => 'accepted',
        ])->save();

        return $inbox;
    }

    public function reject(AggregatorOrder $inbox, User $actor): AggregatorOrder
    {
        $inbox->forceFill(['status' => 'rejected'])->save();

        if ($inbox->order_id) {
            $order = Order::query()->find($inbox->order_id);
            if ($order !== null && $order->status !== OrderStatus::Rejected) {
                $transfer = new OrderStatusTransitionTransfer;
                $transfer->setStatus(OrderStatus::Rejected->value);
                $transfer->setNotes('Aggregator rejection');
                try {
                    $this->orders->transition($order, $actor, $transfer);
                } catch (\Throwable) {
                    $order->forceFill(['status' => OrderStatus::Rejected])->save();
                }
            }
        }

        return $inbox->fresh() ?? $inbox;
    }
}
