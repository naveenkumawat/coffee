<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryLot extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'outlet_id', 'ingredient_id', 'lot_code', 'expires_on',
        'received_base_qty', 'remaining_base_qty', 'unit_cost', 'status',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'expires_on' => 'date',
            'received_base_qty' => 'decimal:3',
            'remaining_base_qty' => 'decimal:3',
            'unit_cost' => 'decimal:4',
        ];
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }
}
