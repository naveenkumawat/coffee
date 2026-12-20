<?php

namespace App\Services\Pos;

use App\Enums\OrderFulfilmentMethod;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\AuditEvent;
use App\Models\Order;
use App\Models\TillSession;
use App\Models\User;
use App\Services\Order\OrderServiceInterface;
use App\Transfers\Order\OrderTransfer;
use Illuminate\Validation\ValidationException;

class PosBillingService implements PosBillingServiceInterface
{
    public function __construct(
        private OrderServiceInterface $orders,
    ) {}

    public function createTicket(User $actor, array $payload, ?TillSession $till = null): Order
    {
        if (! $actor->hasPermission('pos.bill')) {
            throw ValidationException::withMessages([
                'order' => 'You are not allowed to create POS tickets.',
            ]);
        }

        $mode = (string) ($payload['mode'] ?? 'takeaway');
        $fulfilment = match ($mode) {
            'dine_in' => OrderFulfilmentMethod::DineIn->value,
            'walk_in', 'takeaway', 'quick' => OrderFulfilmentMethod::Takeaway->value,
            default => throw ValidationException::withMessages(['mode' => 'Unsupported POS mode.']),
        };

        $transfer = new OrderTransfer;
        $transfer->setCustomerId(isset($payload['customer_id']) ? (int) $payload['customer_id'] : null);
        $transfer->setCustomerName((string) ($payload['customer_name'] ?? 'Walk-in guest'));
        $transfer->setCustomerPhone((string) ($payload['customer_phone'] ?? '0000000000'));
        $transfer->setPickupName((string) ($payload['customer_name'] ?? 'Walk-in guest'));
        $transfer->setPickupPhone((string) ($payload['customer_phone'] ?? '0000000000'));
        $transfer->setFulfilmentMethod($fulfilment);
        $transfer->setPaymentMethod((string) ($payload['payment_method'] ?? PaymentMethod::Cash->apiKey()));
        $transfer->setCafeTableId(isset($payload['cafe_table_id']) ? (int) $payload['cafe_table_id'] : null);
        $transfer->setPromoCode($payload['promo_code'] ?? null);
        $transfer->setItems($payload['items'] ?? []);

        $order = $this->orders->store($actor, $transfer);

        if ($till !== null) {
            $order->forceFill(['till_session_id' => $till->getKey()])->save();
        }

        AuditEvent::query()->create([
            'actor_type' => User::class,
            'actor_id' => $actor->getKey(),
            'action' => 'pos.ticket.created',
            'subject_type' => Order::class,
            'subject_id' => $order->getKey(),
            'payload' => ['mode' => $mode],
        ]);

        return $order->fresh() ?? $order;
    }

    public function voidTicket(Order $order, User $actor, ?string $reason = null): Order
    {
        if (! $actor->hasPermission('pos.void')) {
            throw ValidationException::withMessages([
                'order' => 'You are not allowed to void tickets.',
            ]);
        }

        if ($order->isDiningRound()) {
            $voided = $this->orders->cancelDiningRound($order, $actor, $reason);
        } elseif ($order->status === OrderStatus::PendingPayment) {
            $voided = $this->orders->voidUnpaidRetailOrder($order, $actor, $reason);
        } else {
            throw ValidationException::withMessages([
                'order' => 'Only unpaid POS tickets can be voided here.',
            ]);
        }

        AuditEvent::query()->create([
            'actor_type' => User::class,
            'actor_id' => $actor->getKey(),
            'action' => 'pos.ticket.voided',
            'subject_type' => Order::class,
            'subject_id' => $voided->getKey(),
            'payload' => ['reason' => $reason],
        ]);

        return $voided;
    }
}
