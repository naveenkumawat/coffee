<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseRequisition extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'outlet_id', 'number', 'status', 'requested_by', 'approved_by', 'approved_at',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['approved_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseRequisitionLine::class);
    }
}
