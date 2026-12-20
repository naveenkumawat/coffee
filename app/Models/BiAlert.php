<?php

namespace App\Models;

class BiAlert extends AbstractModel
{
    protected $fillable = ['tenant_id', 'outlet_id', 'kind', 'severity', 'title', 'payload', 'status'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
