<?php

namespace App\Services\Display;

use App\Enums\OrderStatus;
use App\Models\Order;

class TokenBoardService
{
    /**
     * Anonymous public tokens — order number + status only.
     *
     * @return list<array{token: string, status: string}>
     */
    public function snapshot(): array
    {
        return Order::query()
            ->whereIn('status', [
                OrderStatus::Accepted->value,
                OrderStatus::Preparing->value,
                OrderStatus::ReadyForPickup->value,
            ])
            ->orderByDesc('id')
            ->limit(40)
            ->get(['id', 'order_number', 'status'])
            ->map(fn (Order $order): array => [
                'token' => substr((string) $order->order_number, -4),
                'status' => $order->status instanceof OrderStatus ? $order->status->value : (string) $order->status,
            ])
            ->all();
    }
}
