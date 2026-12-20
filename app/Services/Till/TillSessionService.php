<?php

namespace App\Services\Till;

use App\Enums\PaymentAttemptKind;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Models\AuditEvent;
use App\Models\PaymentAttempt;
use App\Models\TillSession;
use App\Models\User;
use App\Support\Tenant\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TillSessionService implements TillSessionServiceInterface
{
    public function __construct(
        private TenantContext $context,
    ) {}

    public function open(User $actor, string $openingCash): TillSession
    {
        if (! $actor->hasPermission('till.open')) {
            throw ValidationException::withMessages([
                'till' => 'You are not allowed to open a till.',
            ]);
        }

        $outletId = $this->context->outletId() ?? $actor->outlet_id;
        if ($outletId === null) {
            throw ValidationException::withMessages([
                'till' => 'An outlet is required to open a till.',
            ]);
        }

        $session = DB::transaction(function () use ($actor, $openingCash, $outletId): TillSession {
            $existing = TillSession::query()
                ->where('outlet_id', $outletId)
                ->where('status', 'open')
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'till' => 'This outlet already has an open till.',
                ]);
            }

            return TillSession::query()->create([
                'outlet_id' => $outletId,
                'user_id' => $actor->getKey(),
                'status' => 'open',
                'opening_cash' => $openingCash,
                'opened_at' => now(),
            ]);
        });

        AuditEvent::query()->create([
            'actor_type' => User::class,
            'actor_id' => $actor->getKey(),
            'action' => 'till.opened',
            'subject_type' => TillSession::class,
            'subject_id' => $session->getKey(),
            'payload' => ['opening_cash' => $openingCash],
        ]);

        return $session;
    }

    public function currentOpen(?int $outletId = null): ?TillSession
    {
        $outletId ??= $this->context->outletId();

        if ($outletId === null) {
            return null;
        }

        return TillSession::query()
            ->where('outlet_id', $outletId)
            ->where('status', 'open')
            ->latest('id')
            ->first();
    }

    public function close(TillSession $session, User $actor, string $closingCash, ?string $notes = null): TillSession
    {
        if (! $actor->hasPermission('till.close')) {
            throw ValidationException::withMessages([
                'till' => 'You are not allowed to close a till.',
            ]);
        }

        return DB::transaction(function () use ($session, $actor, $closingCash, $notes): TillSession {
            /** @var TillSession $locked */
            $locked = TillSession::query()->whereKey($session->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen()) {
                return $locked;
            }

            $cashCaptured = PaymentAttempt::query()
                ->where('till_session_id', $locked->getKey())
                ->where('kind', PaymentAttemptKind::Capture->value)
                ->where('status', PaymentAttemptStatus::Confirmed->value)
                ->where('provider', PaymentMethod::Cash->apiKey())
                ->sum('amount');

            $cashRefunded = PaymentAttempt::query()
                ->where('till_session_id', $locked->getKey())
                ->where('kind', PaymentAttemptKind::Refund->value)
                ->where('status', PaymentAttemptStatus::Confirmed->value)
                ->where('provider', PaymentMethod::Cash->apiKey())
                ->sum('amount');

            $expected = number_format(((float) $locked->opening_cash) + (float) $cashCaptured - (float) $cashRefunded, 2, '.', '');
            $closing = number_format((float) $closingCash, 2, '.', '');
            $variance = number_format((float) $closing - (float) $expected, 2, '.', '');

            $locked->forceFill([
                'status' => 'closed',
                'closing_cash' => $closing,
                'expected_cash' => $expected,
                'variance' => $variance,
                'closed_at' => now(),
                'close_notes' => $notes,
            ])->save();

            AuditEvent::query()->create([
                'actor_type' => User::class,
                'actor_id' => $actor->getKey(),
                'action' => 'till.closed',
                'subject_type' => TillSession::class,
                'subject_id' => $locked->getKey(),
                'payload' => [
                    'expected_cash' => $expected,
                    'closing_cash' => $closing,
                    'variance' => $variance,
                ],
            ]);

            return $locked->fresh() ?? $locked;
        });
    }
}
