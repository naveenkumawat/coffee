<?php

namespace App\Models;

class EdgeSyncReceipt extends AbstractModel
{
    protected $fillable = [
        'tenant_id',
        'edge_node_id',
        'event_id',
        'result',
        'order_id',
        'payload',
        'applied_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'applied_at' => 'datetime',
        ];
    }
}
