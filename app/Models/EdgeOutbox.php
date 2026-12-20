<?php

namespace App\Models;

class EdgeOutbox extends AbstractModel
{
    protected $table = 'edge_outbox';

    protected $fillable = [
        'tenant_id',
        'edge_node_id',
        'edge_event_id',
        'status',
        'attempts',
        'next_retry_at',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'next_retry_at' => 'datetime',
        ];
    }
}
