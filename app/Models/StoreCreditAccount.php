<?php

namespace App\Models;

class StoreCreditAccount extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'customer_id', 'kind', 'balance',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
        ];
    }
}
