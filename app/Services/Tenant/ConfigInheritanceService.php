<?php

namespace App\Services\Tenant;

use App\Models\ConfigSetting;
use App\Models\Outlet;

class ConfigInheritanceService
{
    /**
     * @param  array<string, mixed>  $value
     */
    public function setTenantDefault(string $key, array $value): ConfigSetting
    {
        $existing = ConfigSetting::query()->whereNull('outlet_id')->where('key', $key)->first();
        if ($existing !== null) {
            $existing->forceFill(['value' => $value])->save();

            return $existing;
        }

        $setting = ConfigSetting::query()->create([
            'key' => $key,
            'value' => $value,
        ]);
        $setting->forceFill(['outlet_id' => null])->save();

        return $setting;
    }

    /**
     * @param  array<string, mixed>  $value
     */
    public function setOutletOverride(Outlet $outlet, string $key, array $value): ConfigSetting
    {
        return ConfigSetting::query()->updateOrCreate(
            ['outlet_id' => $outlet->getKey(), 'key' => $key],
            ['value' => $value],
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolve(string $key, ?Outlet $outlet = null): ?array
    {
        if ($outlet !== null) {
            $override = ConfigSetting::query()
                ->where('outlet_id', $outlet->getKey())
                ->where('key', $key)
                ->first();
            if ($override !== null) {
                return $override->value;
            }
        }

        return ConfigSetting::query()
            ->whereNull('outlet_id')
            ->where('key', $key)
            ->first()
            ?->value;
    }
}
