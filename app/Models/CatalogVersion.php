<?php

namespace App\Models;

class CatalogVersion extends AbstractModel
{
    protected $fillable = ['tenant_id', 'version', 'snapshot'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }
}
