<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class SettlementBatch extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'source', 'batch_ref', 'reported_total', 'matched_total', 'status',
    ];

    protected function casts(): array
    {
        return [
            'reported_total' => 'decimal:2',
            'matched_total' => 'decimal:2',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SettlementLine::class);
    }
}
