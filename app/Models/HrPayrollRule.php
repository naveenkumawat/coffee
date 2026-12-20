<?php

namespace App\Models;

class HrPayrollRule extends AbstractModel
{
    protected $fillable = ['tenant_id', 'key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
