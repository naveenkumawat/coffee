<?php

namespace App\Models;

class TenantBillingEvent extends AbstractModel
{
    protected $fillable = ['tenant_id', 'type', 'amount', 'idempotency_key', 'payload'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payload' => 'array',
        ];
    }
}
