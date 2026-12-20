<?php

namespace App\Services\Security;

use App\Enums\PaymentAttemptKind;
use App\Models\AuditEvent;
use App\Models\PaymentAttempt;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class FraudGuardService
{
    public function assertRefundVelocity(User $actor): void
    {
        $count = PaymentAttempt::query()
            ->where('actor_id', $actor->id)
            ->where('kind', PaymentAttemptKind::Refund->value)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($count >= 8) {
            AuditEvent::query()->create([
                'actor_type' => User::class,
                'actor_id' => $actor->id,
                'action' => 'fraud.refund_velocity',
                'subject_type' => User::class,
                'subject_id' => $actor->id,
                'payload' => ['count' => $count],
            ]);
            throw ValidationException::withMessages([
                'payment' => 'Refund velocity limit reached. A manager must review.',
            ]);
        }
    }

    public function assertNotPlatformTender(User $actor): void
    {
        if ($actor->hasPermission('pos.tender') === false && $actor->hasPermission('orders.refund') === false) {
            throw ValidationException::withMessages(['payment' => 'Not allowed.']);
        }
    }
}
