<?php

namespace App\Models;

class InventoryOutletBalance extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'outlet_id', 'ingredient_id', 'quantity',
    ];
}
