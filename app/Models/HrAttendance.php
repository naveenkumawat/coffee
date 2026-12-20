<?php

namespace App\Models;

class HrAttendance extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'outlet_id', 'hr_employee_id', 'hr_shift_id',
        'clock_in_at', 'clock_out_at', 'break_minutes', 'status', 'correction',
    ];

    protected function casts(): array
    {
        return [
            'clock_in_at' => 'datetime',
            'clock_out_at' => 'datetime',
            'break_minutes' => 'integer',
            'correction' => 'array',
        ];
    }
}
