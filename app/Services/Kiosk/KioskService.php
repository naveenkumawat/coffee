<?php

namespace App\Services\Kiosk;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\RegisteredDevice;
use App\Models\User;
use App\Services\Order\OrderServiceInterface;
use App\Services\Payment\PaymentServiceInterface;
use App\Services\Pos\PosBillingServiceInterface;
use App\Transfers\Order\OrderStatusTransitionTransfer;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class KioskService
{
    public function __construct(
        private PosBillingServiceInterface $pos,
        private PaymentServiceInterface $payments,
        private OrderServiceInterface $orders,
    ) {}

    /**
     * @return Collection<int, Product>
     */
    public function catalog(): Collection
    {
        return Product::query()
            ->where('is_active', true)
            ->where('is_available', true)
            ->with(['variants' => fn ($query) => $query->where('is_active', true)->where('is_available', true)])
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * @param  list<array{product_variant_id: int, quantity: int}>  $items
     */
    public function place(User $actor, RegisteredDevice $device, array $items): Order
    {
        if ($device->kind !== 'kiosk' || ! $device->isActive()) {
            throw ValidationException::withMessages(['device' => 'This device is not an active kiosk.']);
        }

        return $this->pos->createTicket($actor, [
            'mode' => 'takeaway',
            'customer_name' => 'Kiosk guest',
            'items' => $items,
        ]);
    }

    public function payAndRelease(Order $order, User $actor, string $idempotencyKey): Order
    {
        if ($order->preparations()->exists()) {
            throw ValidationException::withMessages(['order' => 'Kitchen tickets already exist for this order.']);
        }

        $this->payments->captureTender($order, $actor, [
            'method' => 'cash',
            'amount' => (string) $order->total_amount,
            'idempotency_key' => $idempotencyKey,
        ]);

        $order = $order->fresh() ?? $order;

        if ($order->status === OrderStatus::PaymentConfirmed) {
            $transfer = new OrderStatusTransitionTransfer;
            $transfer->setStatus(OrderStatus::Accepted->value);
            $transfer->setNotes('Kiosk payment confirmed; release to kitchen.');
            $order = $this->orders->transition($order, $actor, $transfer);
        }

        return $order->fresh(['preparations', 'items']) ?? $order;
    }
}
