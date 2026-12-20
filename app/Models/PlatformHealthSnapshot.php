<?php

namespace App\Models;

class PlatformHealthSnapshot extends AbstractModel
{
    protected static bool $tenantScoped = false;

    protected $fillable = ['tenant_count', 'open_tickets', 'failed_jobs', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
