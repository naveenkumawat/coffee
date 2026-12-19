<?php

namespace App\Models;

class VendorCreditNote extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'supplier_id', 'purchase_invoice_id', 'number', 'amount', 'reason',
    ];
}
