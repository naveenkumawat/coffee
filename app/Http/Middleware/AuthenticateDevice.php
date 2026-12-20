<?php

namespace App\Http\Middleware;

use App\Services\Device\DeviceServiceInterface;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateDevice
{
    public function __construct(private DeviceServiceInterface $devices) {}

    public function handle(Request $request, Closure $next, ?string $kind = null): Response
    {
        $token = (string) $request->header('X-Device-Token', '');
        $device = $token !== '' ? $this->devices->authorize($token) : null;

        if ($device === null) {
            abort(401, 'Device token is missing or revoked.');
        }

        if ($kind !== null && $device->kind !== $kind) {
            abort(403, 'This device is not authorised for this surface.');
        }

        $request->attributes->set('registered_device', $device);

        return $next($request);
    }
}
