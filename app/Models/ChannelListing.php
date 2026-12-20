<?php

namespace App\Models;

class ChannelListing extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'outlet_id', 'channel', 'product_id', 'price',
        'is_available', 'weekdays', 'daily_starts_at', 'daily_ends_at',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_available' => 'boolean',
            'weekdays' => 'array',
        ];
    }
}
