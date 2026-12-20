<?php

namespace App\Models;

class Expense extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'journal_entry_id', 'vendor', 'amount', 'category',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
