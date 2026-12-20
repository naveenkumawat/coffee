<?php

namespace App\Services\Tenant;

use App\Models\ConfigSetting;
use App\Models\Outlet;
use App\Models\Tenant;
use App\Models\TenantExport;

class TenantPortabilityService
{
    public function export(Tenant $tenant): TenantExport
    {
        return TenantExport::query()->create([
            'kind' => 'snapshot',
            'payload' => [
                'tenant' => $tenant->only(['name', 'slug', 'timezone', 'currency', 'status', 'settings']),
                'outlets' => Outlet::query()->get(['name', 'slug', 'is_primary', 'is_active'])->toArray(),
                'config' => ConfigSetting::query()->get(['outlet_id', 'key', 'value'])->toArray(),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function restoreSettings(Tenant $tenant, array $payload): Tenant
    {
        $settings = is_array($payload['settings'] ?? null) ? $payload['settings'] : [];
        $tenant->forceFill(['settings' => $settings])->save();

        TenantExport::query()->create([
            'kind' => 'restore',
            'payload' => ['settings' => $settings],
        ]);

        return $tenant->fresh() ?? $tenant;
    }
}
