<?php

namespace App\Models;

class HrPayrollPeriod extends AbstractModel
{
    protected $fillable = ['tenant_id', 'starts_on', 'ends_on', 'status'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }
}
