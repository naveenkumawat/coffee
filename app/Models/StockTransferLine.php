<?php

namespace App\Models;

class StockTransferLine extends AbstractModel
{
    protected static bool $tenantScoped = false;

    protected $fillable = [
        'stock_transfer_id', 'ingredient_id', 'quantity', 'unit', 'quantity_received',
    ];
}
