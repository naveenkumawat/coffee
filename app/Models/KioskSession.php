<?php

namespace App\Models;

class KioskSession extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'outlet_id', 'device_id', 'token_hash', 'cart', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'cart' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}
