<?php

namespace App\Models;

class EdgeInbox extends AbstractModel
{
    protected $table = 'edge_inbox';

    protected $fillable = [
        'tenant_id',
        'edge_node_id',
        'message_id',
        'kind',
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
