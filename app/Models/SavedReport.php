<?php

namespace App\Models;

class SavedReport extends AbstractModel
{
    protected $fillable = ['tenant_id', 'name', 'metric', 'filters'];

    protected function casts(): array
    {
        return ['filters' => 'array'];
    }
}
