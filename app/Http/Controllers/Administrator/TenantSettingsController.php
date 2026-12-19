<?php

namespace App\Http\Controllers\Administrator;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreOutletRequest;
use App\Models\Outlet;
use App\Models\Tenant;
use App\Services\Tenant\TenantServiceInterface;
use App\Support\Tenant\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TenantSettingsController extends Controller
{
    public function __construct(
        private TenantServiceInterface $tenants,
        private TenantContext $context,
    ) {}

    public function edit(): View
    {
        $tenant = Tenant::query()->withoutGlobalScopes()->findOrFail($this->context->requireId());
        $outlets = Outlet::query()->orderBy('name')->get();

        return view('administrator.tenant.edit', [
            'tenant' => $tenant,
            'outlets' => $outlets,
            'panel' => 'administrator',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $tenant = Tenant::query()->withoutGlobalScopes()->findOrFail($this->context->requireId());
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'timezone' => ['required', 'string', 'max:64'],
            'currency' => ['required', 'string', 'size:3'],
        ]);

        $this->tenants->update($tenant, $validated);

        return redirect()->route('administrator.tenant.edit');
    }

    public function storeOutlet(StoreOutletRequest $request): RedirectResponse
    {
        $tenant = Tenant::query()->withoutGlobalScopes()->findOrFail($this->context->requireId());
        $this->tenants->createOutlet($tenant, $request->validated());

        return redirect()->route('administrator.tenant.edit');
    }
}
