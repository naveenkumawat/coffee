<?php

namespace App\Models;

class GoodsReceiptLine extends AbstractModel
{
    protected static bool $tenantScoped = false;

    protected $fillable = [
        'goods_receipt_id', 'purchase_order_line_id', 'ingredient_id', 'quantity', 'unit', 'lot_code', 'expires_on', 'unit_cost',
    ];
}
