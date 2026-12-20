<?php

namespace App\Services\Print;

use App\Models\AuditEvent;
use App\Models\PrintJob;
use App\Models\RegisteredDevice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class PrintJobService
{
    public function __construct(private PrintAdapterInterface $adapter) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function enqueue(string $kind, array $payload, ?RegisteredDevice $device, ?User $actor, ?string $idempotencyKey = null): PrintJob
    {
        return DB::transaction(function () use ($kind, $payload, $device, $actor, $idempotencyKey): PrintJob {
            if ($idempotencyKey !== null) {
                $existing = PrintJob::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            $job = PrintJob::query()->create([
                'outlet_id' => $device?->outlet_id,
                'device_id' => $device?->getKey(),
                'kind' => $kind,
                'status' => 'queued',
                'attempts' => 0,
                'idempotency_key' => $idempotencyKey,
                'payload' => $payload,
            ]);

            $this->attempt($job);

            if ($actor !== null) {
                AuditEvent::query()->create([
                    'actor_type' => User::class,
                    'actor_id' => $actor->getKey(),
                    'action' => 'print.enqueue',
                    'subject_type' => PrintJob::class,
                    'subject_id' => $job->getKey(),
                    'payload' => ['kind' => $kind],
                ]);
            }

            return $job->fresh() ?? $job;
        });
    }

    public function retry(PrintJob $job): PrintJob
    {
        return $this->attempt($job->fresh() ?? $job);
    }

    public function reprint(PrintJob $job, User $actor): PrintJob
    {
        $copy = $this->enqueue(
            (string) $job->kind,
            $job->payload ?? [],
            $job->device_id ? RegisteredDevice::query()->find($job->device_id) : null,
            $actor,
            'reprint-'.$job->getKey().'-'.now()->timestamp,
        );
        $copy->forceFill(['reprint_of_id' => $job->getKey()])->save();

        AuditEvent::query()->create([
            'actor_type' => User::class,
            'actor_id' => $actor->getKey(),
            'action' => 'print.reprint',
            'subject_type' => PrintJob::class,
            'subject_id' => $copy->getKey(),
            'payload' => ['original_id' => $job->getKey()],
        ]);

        return $copy->fresh() ?? $copy;
    }

    protected function attempt(PrintJob $job): PrintJob
    {
        $job->forceFill(['attempts' => (int) $job->attempts + 1])->save();

        try {
            $this->adapter->send($job);
            $job->forceFill(['status' => 'sent', 'last_error' => null])->save();
        } catch (Throwable $exception) {
            $job->forceFill([
                'status' => 'failed',
                'last_error' => $exception->getMessage(),
            ])->save();

            if ((int) $job->attempts > 5) {
                throw ValidationException::withMessages([
                    'print' => 'Print job exceeded retry limit.',
                ]);
            }
        }

        return $job->fresh() ?? $job;
    }
}
