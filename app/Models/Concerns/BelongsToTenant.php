<?php

namespace App\Models\Concerns;

use App\Models\Outlet;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Support\Tenant\TenantContext;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function ($model): void {
            if (! static::isTenantScoped()) {
                return;
            }

            $context = app(TenantContext::class);

            if ($model->getAttribute('tenant_id') === null) {
                $model->setAttribute('tenant_id', $context->id() ?? $context->defaultId());
            }

            if (in_array('outlet_id', $model->getFillable(), true) && $model->getAttribute('outlet_id') === null && $context->outletId() !== null) {
                $model->setAttribute('outlet_id', $context->outletId());
            }
        });
    }

    public static function isTenantScoped(): bool
    {
        return static::$tenantScoped ?? true;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }
}
