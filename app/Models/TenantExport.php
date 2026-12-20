<?php

namespace App\Models;

class TenantExport extends AbstractModel
{
    protected $fillable = ['tenant_id', 'kind', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
