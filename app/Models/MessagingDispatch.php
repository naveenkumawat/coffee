<?php

namespace App\Models;

class MessagingDispatch extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'channel', 'status', 'idempotency_key', 'payload',
    ];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
