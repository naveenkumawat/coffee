<?php

namespace App\Services\Entitlement;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantEntitlement;
use App\Models\TenantSubscription;
use App\Support\Tenant\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EntitlementService implements EntitlementServiceInterface
{
    public function __construct(
        private TenantContext $context,
    ) {}

    public function featureEnabled(string $feature, ?int $tenantId = null): bool
    {
        $tenantId ??= $this->context->id() ?? $this->context->defaultId();

        $row = TenantEntitlement::query()
            ->where('tenant_id', $tenantId)
            ->where('feature_key', $feature)
            ->first();

        if ($row === null) {
            return true;
        }

        return $row->enabled;
    }

    public function assertFeature(string $feature): void
    {
        if (! $this->featureEnabled($feature)) {
            abort(403, 'This feature is not included in the current plan.');
        }
    }

    public function assignPlan(Tenant $tenant, Plan $plan, string $notes = ''): TenantSubscription
    {
        return DB::transaction(function () use ($tenant, $plan, $notes): TenantSubscription {
            TenantSubscription::query()
                ->where('tenant_id', $tenant->id)
                ->where('status', 'active')
                ->update(['status' => 'ended', 'ends_at' => now()]);

            $subscription = TenantSubscription::query()->create([
                'tenant_id' => $tenant->id,
                'plan_id' => $plan->id,
                'status' => 'active',
                'billing_method' => 'manual',
                'starts_at' => now(),
                'notes' => $notes,
            ]);

            $features = is_array($plan->features) ? $plan->features : [];
            foreach ($features as $key => $value) {
                if ($key === 'outlets') {
                    TenantEntitlement::query()->updateOrCreate(
                        ['tenant_id' => $tenant->id, 'feature_key' => 'outlets'],
                        ['enabled' => true, 'limit_value' => (int) $value],
                    );

                    continue;
                }

                TenantEntitlement::query()->updateOrCreate(
                    ['tenant_id' => $tenant->id, 'feature_key' => (string) $key],
                    ['enabled' => (bool) $value],
                );
            }

            return $subscription;
        });
    }

    public function setFeature(int $tenantId, string $feature, bool $enabled, ?int $limit = null): TenantEntitlement
    {
        if ($tenantId < 1) {
            throw ValidationException::withMessages(['tenant' => 'Tenant is required.']);
        }

        return TenantEntitlement::query()->updateOrCreate(
            ['tenant_id' => $tenantId, 'feature_key' => $feature],
            ['enabled' => $enabled, 'limit_value' => $limit],
        );
    }
}
