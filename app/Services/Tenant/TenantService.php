<?php

namespace App\Services\Tenant;

use App\Enums\UserRole;
use App\Models\Outlet;
use App\Models\OutletMembership;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenant\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TenantService implements TenantServiceInterface
{
    public function __construct(private TenantContext $context) {}

    public function onboard(array $payload): array
    {
        $slug = Str::slug((string) ($payload['slug'] ?? $payload['name']));

        if ($slug === '' || Tenant::query()->withoutGlobalScopes()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['slug' => 'The tenant slug is invalid or already taken.']);
        }

        return DB::transaction(function () use ($payload, $slug): array {
            $tenant = Tenant::query()->create([
                'name' => $payload['name'],
                'slug' => $slug,
                'timezone' => $payload['timezone'] ?? 'Asia/Kolkata',
                'currency' => $payload['currency'] ?? 'INR',
                'status' => 'active',
            ]);

            $this->context->set((int) $tenant->getKey());

            $outlet = Outlet::query()->create([
                'tenant_id' => $tenant->getKey(),
                'name' => $payload['outlet_name'] ?? 'Main',
                'slug' => 'main',
                'timezone' => $tenant->timezone,
                'is_primary' => true,
                'is_active' => true,
            ]);

            $owner = User::query()->create([
                'tenant_id' => $tenant->getKey(),
                'outlet_id' => $outlet->getKey(),
                'name' => $payload['owner_name'],
                'email' => $payload['owner_email'],
                'role' => UserRole::Owner,
                'password' => $payload['owner_password'],
                'is_active' => true,
            ]);

            OutletMembership::query()->create([
                'user_id' => $owner->getKey(),
                'outlet_id' => $outlet->getKey(),
                'is_primary' => true,
            ]);

            return ['tenant' => $tenant, 'outlet' => $outlet, 'owner' => $owner];
        });
    }

    public function update(Tenant $tenant, array $payload): Tenant
    {
        $tenant->fill(array_intersect_key($payload, array_flip(['name', 'timezone', 'currency', 'status', 'settings'])));
        $tenant->save();

        return $tenant->fresh();
    }

    public function suspend(Tenant $tenant): Tenant
    {
        $tenant->forceFill(['status' => 'suspended'])->save();

        return $tenant->fresh() ?? $tenant;
    }

    public function activate(Tenant $tenant): Tenant
    {
        $tenant->forceFill(['status' => 'active'])->save();

        return $tenant->fresh() ?? $tenant;
    }

    public function createOutlet(Tenant $tenant, array $payload): Outlet
    {
        $slug = Str::slug((string) ($payload['slug'] ?? $payload['name']));

        if ($slug === '') {
            throw ValidationException::withMessages(['slug' => 'The outlet slug is invalid.']);
        }

        return Outlet::query()->create([
            'tenant_id' => $tenant->getKey(),
            'name' => $payload['name'],
            'slug' => $slug,
            'timezone' => $payload['timezone'] ?? $tenant->timezone,
            'is_primary' => false,
            'is_active' => true,
        ]);
    }
}
