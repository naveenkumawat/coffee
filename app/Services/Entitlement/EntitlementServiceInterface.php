<?php

namespace App\Services\Entitlement;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantEntitlement;
use App\Models\TenantSubscription;

interface EntitlementServiceInterface
{
    public function featureEnabled(string $feature, ?int $tenantId = null): bool;

    public function assertFeature(string $feature): void;

    public function assignPlan(Tenant $tenant, Plan $plan, string $notes = ''): TenantSubscription;

    public function setFeature(int $tenantId, string $feature, bool $enabled, ?int $limit = null): TenantEntitlement;
}
