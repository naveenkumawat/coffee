<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends AbstractModel
{
    protected $fillable = ['tenant_id', 'name', 'slug'];

    public function outlets(): HasMany
    {
        return $this->hasMany(Outlet::class);
    }
}
