<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTransfer extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'from_outlet_id', 'to_outlet_id', 'number', 'status', 'idempotency_key', 'dispatched_at', 'received_at',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(StockTransferLine::class);
    }
}
