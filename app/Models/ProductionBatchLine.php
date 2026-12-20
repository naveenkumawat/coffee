<?php

namespace App\Models;

class ProductionBatchLine extends AbstractModel
{
    protected static bool $tenantScoped = false;

    protected $fillable = [
        'production_batch_id', 'ingredient_id', 'direction', 'quantity', 'unit', 'unit_cost',
    ];
}
