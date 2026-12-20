<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Tenant;
use App\Services\Entitlement\EntitlementServiceInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PlanController extends Controller
{
    public function __construct(private EntitlementServiceInterface $entitlements) {}

    public function index(): View
    {
        return view('platform.plans.index', [
            'panel' => 'platform',
            'plans' => Plan::query()->orderBy('name')->get(),
            'tenants' => Tenant::query()->withoutGlobalScopes()->orderBy('name')->get(),
        ]);
    }

    public function assign(Request $request): RedirectResponse
    {
        abort_unless($request->user('platform')?->hasPermission('entitlements.manage'), 403);
        $validated = $request->validate([
            'tenant_id' => ['required', 'integer'],
            'plan_id' => ['required', 'integer'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $tenant = Tenant::query()->withoutGlobalScopes()->findOrFail($validated['tenant_id']);
        $plan = Plan::query()->findOrFail($validated['plan_id']);
        $this->entitlements->assignPlan($tenant, $plan, $validated['notes'] ?? '');

        return redirect()->route('platform.plans.index');
    }
}
