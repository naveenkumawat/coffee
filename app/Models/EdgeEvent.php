<?php

namespace App\Models;

class EdgeEvent extends AbstractModel
{
    protected $fillable = [
        'tenant_id',
        'outlet_id',
        'edge_node_id',
        'edge_device_id',
        'event_id',
        'depends_on',
        'seq',
        'type',
        'payload',
        'occurred_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'occurred_at' => 'datetime',
            'seq' => 'integer',
        ];
    }
}
