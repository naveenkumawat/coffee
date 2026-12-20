<?php

namespace App\Services\Integration;

use App\Jobs\ProcessIntegrationJob;
use App\Models\IntegrationConnection;
use App\Models\IntegrationJob;
use Illuminate\Support\Facades\Crypt;

class IntegrationRegistry
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function register(string $provider, string $kind, string $secret, array $config = []): IntegrationConnection
    {
        return IntegrationConnection::query()->updateOrCreate(
            ['provider' => $provider, 'kind' => $kind],
            [
                'status' => 'active',
                'secret' => $secret,
                'config' => $config,
            ],
        );
    }

    public function verifySignature(IntegrationConnection $connection, string $raw, string $signature): bool
    {
        $secret = (string) $connection->secret;
        $expected = hash_hmac('sha256', $raw, $secret);

        return $signature !== '' && hash_equals($expected, $signature);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function enqueue(string $kind, array $payload, string $idempotencyKey, ?IntegrationConnection $connection = null): IntegrationJob
    {
        $existing = IntegrationJob::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return $existing;
        }

        $job = IntegrationJob::query()->create([
            'integration_connection_id' => $connection?->getKey(),
            'kind' => $kind,
            'status' => 'pending',
            'attempts' => 0,
            'idempotency_key' => $idempotencyKey,
            'payload' => $payload,
        ]);

        if (! app()->runningUnitTests()) {
            ProcessIntegrationJob::dispatch($job->getKey());
        }

        return $job;
    }

    public function process(IntegrationJob $job): IntegrationJob
    {
        $job->forceFill([
            'attempts' => (int) $job->attempts + 1,
        ])->save();

        $shouldFail = (bool) (($job->payload ?? [])['fail'] ?? false);
        if ($shouldFail && (int) $job->attempts < 2) {
            $job->forceFill([
                'status' => 'retrying',
                'last_error' => 'simulated_failure',
            ])->save();

            return $job;
        }

        $job->forceFill([
            'status' => 'completed',
            'last_error' => null,
        ])->save();

        return $job->fresh() ?? $job;
    }

    public function healthCheck(IntegrationConnection $connection): IntegrationConnection
    {
        $healthy = $connection->status === 'active' && filled($connection->secret);
        $connection->forceFill([
            'last_checked_at' => now(),
            'last_health' => $healthy ? 'ok' : 'down',
        ])->save();

        return $connection;
    }

    public function secretFingerprint(IntegrationConnection $connection): string
    {
        return substr(hash('sha256', Crypt::encryptString((string) $connection->getKey())), 0, 12);
    }
}
