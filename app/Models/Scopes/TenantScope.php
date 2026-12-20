<?php

namespace App\Models\Scopes;

use App\Models\Concerns\BelongsToTenant;
use App\Support\Tenant\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! in_array(BelongsToTenant::class, class_uses_recursive($model), true)) {
            return;
        }

        if (! $model::isTenantScoped()) {
            return;
        }

        $context = app(TenantContext::class);
        $tenantId = $context->id();

        if ($tenantId === null) {
            return;
        }

        $builder->where($model->getTable().'.tenant_id', $tenantId);
    }
}
