<?php

namespace App\Models;

class HrShift extends AbstractModel
{
    protected $fillable = ['tenant_id', 'outlet_id', 'hr_employee_id', 'starts_at', 'ends_at', 'status'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}
