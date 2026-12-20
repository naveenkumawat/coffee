<?php

namespace App\Models;

class HrLeaveRequest extends AbstractModel
{
    protected $fillable = ['tenant_id', 'hr_employee_id', 'starts_on', 'ends_on', 'days', 'status', 'reason'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'days' => 'decimal:2',
        ];
    }
}
