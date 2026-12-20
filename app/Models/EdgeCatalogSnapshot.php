<?php

namespace App\Models;

class EdgeCatalogSnapshot extends AbstractModel
{
    protected $fillable = [
        'tenant_id',
        'outlet_id',
        'edge_node_id',
        'version',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'payload' => 'array',
        ];
    }
}
