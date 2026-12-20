<?php

namespace App\Models;

class SettlementLine extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'settlement_batch_id', 'reference_type', 'reference_id',
        'amount', 'fee_amount', 'status',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'fee_amount' => 'decimal:2',
        ];
    }
}
