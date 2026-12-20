<?php

namespace App\Models;

class HrPayslip extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'hr_payroll_period_id', 'hr_employee_id', 'snapshot',
        'gross', 'net', 'status', 'payment_status', 'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'gross' => 'decimal:2',
            'net' => 'decimal:2',
        ];
    }
}
