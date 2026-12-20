<?php

namespace App\Models;

class IntegrationConnection extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'provider', 'kind', 'status', 'secret', 'config',
        'last_checked_at', 'last_health',
    ];

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'config' => 'array',
            'last_checked_at' => 'datetime',
        ];
    }
}
