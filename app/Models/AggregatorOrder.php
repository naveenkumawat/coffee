<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AggregatorOrder extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'outlet_id', 'order_id', 'partner', 'partner_order_id',
        'status', 'payout_amount', 'payload',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'payout_amount' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
