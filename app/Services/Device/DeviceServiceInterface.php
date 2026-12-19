<?php

namespace App\Services\Device;

use App\Models\RegisteredDevice;

interface DeviceServiceInterface
{
    /**
     * @return array{device: RegisteredDevice, token: string}
     */
    public function register(string $name, ?int $outletId = null): array;

    public function authorize(string $token): ?RegisteredDevice;

    public function revoke(RegisteredDevice $device): RegisteredDevice;
}
