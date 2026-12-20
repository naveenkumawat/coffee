<?php

namespace App\Models;

class IntegrationJob extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'integration_connection_id', 'kind', 'status',
        'attempts', 'idempotency_key', 'payload', 'last_error',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }
}
