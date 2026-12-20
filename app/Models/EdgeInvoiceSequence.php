<?php

namespace App\Models;

class EdgeInvoiceSequence extends AbstractModel
{
    protected $fillable = [
        'tenant_id',
        'edge_node_id',
        'last_number',
    ];

    protected function casts(): array
    {
        return [
            'last_number' => 'integer',
        ];
    }
}
