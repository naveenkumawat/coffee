<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Stocktake extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'outlet_id', 'number', 'status', 'counted_by', 'posted_at',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(StocktakeLine::class);
    }
}
