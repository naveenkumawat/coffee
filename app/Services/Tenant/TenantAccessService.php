<?php

namespace App\Services\Tenant;

use App\Models\AuditEvent;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Models\TenantAccessGrant;
use Illuminate\Validation\ValidationException;

class TenantAccessService
{
    public function grant(PlatformUser $actor, Tenant $tenant, string $reason): TenantAccessGrant
    {
        if ($actor->hasPermission('orders.refund') || $actor->hasPermission('pos.tender')) {
            throw ValidationException::withMessages(['access' => 'Platform actors cannot receive payment permissions.']);
        }

        $grant = TenantAccessGrant::query()->create([
            'tenant_id' => $tenant->getKey(),
            'actor_type' => PlatformUser::class,
            'actor_id' => $actor->getKey(),
            'reason' => $reason,
            'started_at' => now(),
        ]);

        AuditEvent::query()->create([
            'tenant_id' => $tenant->getKey(),
            'actor_type' => PlatformUser::class,
            'actor_id' => $actor->getKey(),
            'action' => 'tenant.access.granted',
            'subject_type' => Tenant::class,
            'subject_id' => $tenant->getKey(),
            'payload' => ['reason' => $reason, 'grant_id' => $grant->getKey()],
        ]);

        return $grant;
    }

    public function revoke(TenantAccessGrant $grant): TenantAccessGrant
    {
        $grant->forceFill(['ended_at' => now()])->save();
        AuditEvent::query()->create([
            'tenant_id' => $grant->tenant_id,
            'actor_type' => $grant->actor_type,
            'actor_id' => $grant->actor_id,
            'action' => 'tenant.access.revoked',
            'subject_type' => Tenant::class,
            'subject_id' => $grant->tenant_id,
            'payload' => ['grant_id' => $grant->getKey()],
        ]);

        return $grant->fresh() ?? $grant;
    }
}
