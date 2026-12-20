<?php

namespace App\Http\Middleware;

use App\Models\Outlet;
use App\Models\Tenant;
use App\Support\Tenant\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantContext
{
    public function __construct(private TenantContext $context) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $headerName = (string) config('coffee.tenancy.header', 'X-Coffee-Tenant');
        $outletHeader = (string) config('coffee.tenancy.outlet_header', 'X-Coffee-Outlet');

        $tenantId = $this->positiveInt($request->header($headerName));
        $outletId = $this->positiveInt($request->header($outletHeader));

        $user = $request->user('admin') ?? $request->user('web') ?? $request->user();

        if ($tenantId === null && $user !== null && isset($user->tenant_id)) {
            $tenantId = (int) $user->tenant_id;
        }

        if ($outletId === null && $user !== null && isset($user->outlet_id) && $user->outlet_id !== null) {
            $outletId = (int) $user->outlet_id;
        }

        if ($tenantId === null) {
            $tenantId = $this->context->defaultId();
        }

        if (! Tenant::query()->withoutGlobalScopes()->whereKey($tenantId)->where('status', 'active')->exists()) {
            $tenantId = $this->context->defaultId();
        }

        if ($outletId !== null) {
            $belongs = Outlet::query()
                ->withoutGlobalScopes()
                ->whereKey($outletId)
                ->where('tenant_id', $tenantId)
                ->exists();

            if (! $belongs) {
                $outletId = null;
            }
        }

        if ($outletId === null) {
            $outletId = Outlet::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('is_primary', true)
                ->value('id');
        }

        $this->context->set($tenantId, $outletId !== null ? (int) $outletId : null);

        return $next($request);
    }

    private function positiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }
}
