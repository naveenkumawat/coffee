<?php

namespace App\Models;

class ComboComponent extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'combo_product_id', 'component_product_id', 'quantity',
    ];
}
