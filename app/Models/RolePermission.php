<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RolePermission extends AbstractModel
{
    protected static bool $tenantScoped = false;

    protected $fillable = [
        'tenant_id',
        'role',
        'permission_id',
    ];

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }
}
