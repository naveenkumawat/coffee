<?php

namespace App\Models;

class GiftCard extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'code_hash', 'balance', 'status', 'issued_to_customer_id', 'expires_at', 'last_redemption_key',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'balance' => 'decimal:2',
        ];
    }
}
