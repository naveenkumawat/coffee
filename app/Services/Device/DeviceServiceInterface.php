<?php

namespace App\Services\Device;

use App\Models\RegisteredDevice;

interface DeviceServiceInterface
{
    /**
     * @return array{device: RegisteredDevice, token: string}
     */
    public function register(string $name, ?int $outletId = null, string $kind = 'pos', ?string $station = null): array;

    public function authorize(string $token): ?RegisteredDevice;

    public function heartbeat(RegisteredDevice $device): RegisteredDevice;

    public function revoke(RegisteredDevice $device): RegisteredDevice;
}
