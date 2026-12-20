<?php

namespace App\Models;

class MarketingDispatch extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'customer_id', 'kind', 'channel', 'status', 'idempotency_key', 'payload',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }
}
