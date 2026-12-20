<?php

namespace App\Services\Entitlement;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantBillingEvent;
use App\Models\TenantEntitlement;
use App\Models\TenantSubscription;

interface EntitlementServiceInterface
{
    public function featureEnabled(string $feature, ?int $tenantId = null): bool;

    public function assertFeature(string $feature): void;

    public function assignPlan(Tenant $tenant, Plan $plan, string $notes = ''): TenantSubscription;

    public function setFeature(int $tenantId, string $feature, bool $enabled, ?int $limit = null): TenantEntitlement;

    public function startTrial(Tenant $tenant, Plan $plan, int $days = 14): TenantSubscription;

    public function renew(TenantSubscription $subscription, int $days = 30): TenantSubscription;

    public function recordBillingEvent(Tenant $tenant, string $type, string $amount, string $idempotencyKey): TenantBillingEvent;
}
