<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CustomRole extends AbstractModel
{
    protected $fillable = [
        'tenant_id',
        'name',
        'slug',
        'base_role',
    ];

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'custom_role_permissions')->withTimestamps();
    }
}
