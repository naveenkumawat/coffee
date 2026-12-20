<?php

namespace App\Models;

class GstEinvoiceDocument extends AbstractModel
{
    protected $fillable = ['tenant_id', 'order_id', 'status', 'irn', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
