<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreCreditTransaction extends AbstractModel
{
    protected static bool $tenantScoped = true;

    protected $fillable = [
        'tenant_id', 'store_credit_account_id', 'type', 'amount',
        'idempotency_key', 'reference_type', 'reference_id', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    public function storeCreditAccount(): BelongsTo
    {
        return $this->belongsTo(StoreCreditAccount::class);
    }
}
