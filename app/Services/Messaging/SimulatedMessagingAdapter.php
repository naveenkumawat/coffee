<?php

namespace App\Services\Messaging;

use App\Models\MessagingDispatch;

class SimulatedMessagingAdapter
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function send(string $channel, array $payload, string $idempotencyKey): MessagingDispatch
    {
        $existing = MessagingDispatch::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return $existing;
        }

        return MessagingDispatch::query()->create([
            'channel' => $channel,
            'status' => 'simulated',
            'idempotency_key' => $idempotencyKey,
            'payload' => $payload,
        ]);
    }
}
