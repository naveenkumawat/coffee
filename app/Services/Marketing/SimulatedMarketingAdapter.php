<?php

namespace App\Services\Marketing;

use App\Models\MarketingDispatch;
use App\Models\User;

class SimulatedMarketingAdapter
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function dispatch(User $customer, string $kind, array $payload, string $idempotencyKey): MarketingDispatch
    {
        $existing = MarketingDispatch::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return $existing;
        }

        return MarketingDispatch::query()->create([
            'customer_id' => $customer->getKey(),
            'kind' => $kind,
            'channel' => 'simulated',
            'status' => 'simulated',
            'idempotency_key' => $idempotencyKey,
            'payload' => $payload,
        ]);
    }
}
