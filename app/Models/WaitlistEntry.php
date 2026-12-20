<?php

namespace App\Models;

class WaitlistEntry extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'outlet_id', 'party_name', 'covers', 'status', 'queued_at', 'seated_at',
    ];

    protected function casts(): array
    {
        return [
            'queued_at' => 'datetime',
            'seated_at' => 'datetime',
            'covers' => 'integer',
        ];
    }
}
