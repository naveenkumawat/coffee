<?php

namespace App\Models;

class PurchaseRequisitionLine extends AbstractModel
{
    protected static bool $tenantScoped = false;

    protected $fillable = [
        'purchase_requisition_id', 'ingredient_id', 'quantity', 'unit',
    ];
}
