<?php

namespace App\Http\Controllers\Administrator;

use App\Http\Controllers\Controller;
use App\Models\RegisteredDevice;
use App\Services\Device\DeviceServiceInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DeviceController extends Controller
{
    public function __construct(private DeviceServiceInterface $devices) {}

    public function index(): View
    {
        abort_unless(request()->user('admin')?->hasPermission('devices.manage'), 403);

        return view('administrator.devices.index', [
            'devices' => RegisteredDevice::query()->latest()->paginate(20),
            'issuedToken' => session('device_token'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user('admin')?->hasPermission('devices.manage'), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['nullable', 'in:pos,kds,kiosk,token,printer'],
            'station' => ['nullable', 'in:bar,kitchen'],
        ]);
        $issued = $this->devices->register(
            $validated['name'],
            null,
            $validated['kind'] ?? 'pos',
            $validated['station'] ?? null,
        );

        return redirect()->route('administrator.devices.index')->with('device_token', $issued['token']);
    }

    public function revoke(RegisteredDevice $device): RedirectResponse
    {
        abort_unless(request()->user('admin')?->hasPermission('devices.manage'), 403);
        $this->devices->revoke($device);

        return redirect()->route('administrator.devices.index');
    }
}
