<?php

namespace App\Models;

class AccountingExport extends AbstractModel
{
    protected $fillable = ['tenant_id', 'adapter', 'status', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
