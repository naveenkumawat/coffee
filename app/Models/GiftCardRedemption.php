<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GiftCardRedemption extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'gift_card_id', 'amount', 'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }
}
