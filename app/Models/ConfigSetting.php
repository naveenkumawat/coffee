<?php

namespace App\Models;

class ConfigSetting extends AbstractModel
{
    protected $fillable = ['tenant_id', 'outlet_id', 'key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
