<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\OnboardTenantRequest;
use App\Models\Tenant;
use App\Services\Platform\PlatformHealthService;
use App\Services\Tenant\HeadOfficeService;
use App\Services\Tenant\TenantPortabilityService;
use App\Services\Tenant\TenantServiceInterface;
use App\Support\Tenant\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class TenantController extends Controller
{
    public function __construct(
        private TenantServiceInterface $tenants,
        private TenantContext $context,
        private HeadOfficeService $headOffice,
        private TenantPortabilityService $portability,
        private PlatformHealthService $health,
    ) {}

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

    public function show(Tenant $tenant): View
    {
        $this->context->set((int) $tenant->getKey());

        return view('platform.tenants.show', [
            'panel' => 'platform',
            'tenant' => $tenant,
            'kpis' => $this->headOffice->kpis(),
            'export' => $this->portability->export($tenant),
            'health' => $this->health->snapshot(),
        ]);
    }

    public function suspend(Tenant $tenant): RedirectResponse
    {
        abort_unless(request()->user('platform')?->isAdmin(), 403);
        $this->tenants->suspend($tenant);

        return redirect()->route('platform.tenants.show', $tenant);
    }
}
