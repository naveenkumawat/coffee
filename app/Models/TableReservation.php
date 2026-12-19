<?php

namespace App\Models;

class TableReservation extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'outlet_id', 'cafe_table_id', 'guest_name', 'guest_phone',
        'covers', 'starts_at', 'ends_at', 'status',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'covers' => 'integer',
        ];
    }
}
