<?php

namespace App\Models;

class HrExpense extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'hr_employee_id', 'kind', 'amount', 'status', 'memo', 'idempotency_key',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
