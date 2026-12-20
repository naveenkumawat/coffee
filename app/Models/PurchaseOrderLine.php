<?php

namespace App\Models;

class PurchaseOrderLine extends AbstractModel
{
    protected static bool $tenantScoped = false;

    protected $fillable = [
        'purchase_order_id', 'ingredient_id', 'quantity_ordered', 'quantity_received', 'unit', 'unit_cost',
    ];
}
