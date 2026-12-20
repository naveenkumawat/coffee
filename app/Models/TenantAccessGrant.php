<?php

namespace App\Models;

class TenantAccessGrant extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'actor_type', 'actor_id', 'reason', 'started_at', 'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }
}
