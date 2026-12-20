<?php

namespace App\Models;

class JournalLine extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'journal_entry_id', 'gl_account_id', 'debit', 'credit',
    ];

    protected function casts(): array
    {
        return [
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
        ];
    }
}
