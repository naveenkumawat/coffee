<?php

namespace App\Models;

class BiForecast extends AbstractModel
{
    protected $fillable = ['tenant_id', 'outlet_id', 'metric', 'series', 'holdout'];

    protected function casts(): array
    {
        return [
            'series' => 'array',
            'holdout' => 'array',
        ];
    }
}
