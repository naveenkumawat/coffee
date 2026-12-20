<?php

namespace App\Models;

class EdgeDevice extends AbstractModel
{
    protected $fillable = [
        'tenant_id',
        'outlet_id',
        'edge_node_id',
        'registered_device_id',
        'uuid',
        'token_hash',
        'permissions',
        'permission_expires_at',
        'revoked_at',
        'last_authorized_at',
    ];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'permission_expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_authorized_at' => 'datetime',
        ];
    }

    public function isUsable(): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        if ($this->permission_expires_at !== null && $this->permission_expires_at->lte(now())) {
            return false;
        }

        return true;
    }

    public function allows(string $permission): bool
    {
        return in_array($permission, $this->permissions ?? [], true);
    }
}
