<?php

namespace App\Models;

class CustomerConsent extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'customer_id', 'channel', 'granted', 'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'granted' => 'boolean',
            'recorded_at' => 'datetime',
        ];
    }
}
