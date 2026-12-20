<?php

namespace App\Models;

class StocktakeLine extends AbstractModel
{
    protected static bool $tenantScoped = false;

    protected $fillable = [
        'stocktake_id', 'ingredient_id', 'system_qty', 'counted_qty', 'reason',
    ];
}
