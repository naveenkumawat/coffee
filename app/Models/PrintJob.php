<?php

namespace App\Models;

class PrintJob extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'outlet_id', 'device_id', 'kind', 'status', 'attempts',
        'idempotency_key', 'reprint_of_id', 'payload', 'last_error',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
        ];
    }
}
