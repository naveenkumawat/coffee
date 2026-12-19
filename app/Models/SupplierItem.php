<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierItem extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'supplier_id', 'ingredient_id', 'supplier_sku', 'purchase_unit', 'conversion_to_base', 'list_price', 'lead_time_days',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'conversion_to_base' => 'decimal:6',
            'list_price' => 'decimal:4',
            'lead_time_days' => 'integer',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }
}
