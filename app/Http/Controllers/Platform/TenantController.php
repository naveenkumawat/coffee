<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\OnboardTenantRequest;
use App\Models\Tenant;
use App\Services\Tenant\TenantServiceInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class TenantController extends Controller
{
    public function __construct(private TenantServiceInterface $tenants) {}

    public function index(): View
    {
        return view('platform.tenants.index', [
            'panel' => 'platform',
            'tenants' => Tenant::query()
                ->withoutGlobalScopes()
                ->withCount(['outlets' => fn ($query) => $query->withoutGlobalScopes()])
                ->latest()
                ->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('platform.tenants.create', ['panel' => 'platform']);
    }

    public function store(OnboardTenantRequest $request): RedirectResponse
    {
        $this->tenants->onboard($request->validated());

        return redirect()->route('platform.tenants.index');
    }
}
