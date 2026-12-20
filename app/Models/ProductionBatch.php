<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductionBatch extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'outlet_id', 'recipe_id', 'recipe_stage_id', 'number', 'status',
        'planned_yield', 'actual_yield', 'yield_unit', 'theoretical_cost', 'actual_cost', 'idempotency_key',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(ProductionBatchLine::class);
    }
}
