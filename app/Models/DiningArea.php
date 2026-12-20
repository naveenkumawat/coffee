<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class DiningArea extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'outlet_id', 'name', 'sort_order',
    ];

    public function tables(): HasMany
    {
        return $this->hasMany(CafeTable::class);
    }
}
