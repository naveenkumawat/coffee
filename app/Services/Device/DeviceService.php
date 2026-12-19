<?php

namespace App\Services\Device;

use App\Models\RegisteredDevice;
use App\Support\Tenant\TenantContext;
use Illuminate\Support\Str;

class DeviceService implements DeviceServiceInterface
{
    public function __construct(
        private TenantContext $context,
    ) {}

    /**
     * @return array{device: RegisteredDevice, token: string}
     */
    public function register(string $name, ?int $outletId = null, string $kind = 'pos', ?string $station = null): array
    {
        $token = Str::random(48);
        $device = RegisteredDevice::query()->create([
            'outlet_id' => $outletId ?? $this->context->outletId() ?? 1,
            'name' => $name,
            'kind' => $kind,
            'station' => $station,
            'token_hash' => hash('sha256', $token),
            'status' => 'active',
        ]);

        return ['device' => $device, 'token' => $token];
    }

    public function authorize(string $token): ?RegisteredDevice
    {
        $device = RegisteredDevice::query()
            ->where('token_hash', hash('sha256', $token))
            ->first();

        if ($device === null || ! $device->isActive()) {
            return null;
        }

        $device->forceFill([
            'last_seen_at' => now(),
            'heartbeat_at' => now(),
        ])->save();

        return $device;
    }

    public function heartbeat(RegisteredDevice $device): RegisteredDevice
    {
        $device->forceFill([
            'last_seen_at' => now(),
            'heartbeat_at' => now(),
        ])->save();

        return $device;
    }

    public function revoke(RegisteredDevice $device): RegisteredDevice
    {
        $device->forceFill([
            'status' => 'revoked',
            'revoked_at' => now(),
        ])->save();

        return $device;
    }
}
