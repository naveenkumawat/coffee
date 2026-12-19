<?php

namespace App\Models;

class IngredientUomConversion extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'ingredient_id', 'from_unit', 'to_unit', 'factor',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['factor' => 'decimal:6'];
    }
}
