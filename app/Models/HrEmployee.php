<?php

namespace App\Models;

class HrEmployee extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'outlet_id', 'user_id', 'hr_department_id',
        'employee_number', 'hourly_rate', 'leave_balance', 'profile',
    ];

    protected function casts(): array
    {
        return [
            'hourly_rate' => 'decimal:2',
            'leave_balance' => 'decimal:2',
            'profile' => 'array',
        ];
    }
}
