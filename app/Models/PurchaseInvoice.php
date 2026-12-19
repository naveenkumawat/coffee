<?php

namespace App\Models;

class PurchaseInvoice extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'supplier_id', 'purchase_order_id', 'goods_receipt_id', 'number',
        'subtotal', 'tax_amount', 'total', 'paid_amount', 'status', 'idempotency_key',
    ];
}
