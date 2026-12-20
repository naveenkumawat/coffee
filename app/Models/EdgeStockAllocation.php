<?php

namespace App\Models;

class EdgeStockAllocation extends AbstractModel
{
    protected $fillable = [
        'tenant_id',
        'outlet_id',
        'edge_node_id',
        'edge_event_id',
        'product_variant_id',
        'quantity',
        'consume_key',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }
}
