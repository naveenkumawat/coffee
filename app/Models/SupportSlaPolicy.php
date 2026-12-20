<?php

namespace App\Models;

class SupportSlaPolicy extends AbstractModel
{
    protected static bool $tenantScoped = false;

    protected $fillable = [
        'tenant_id',
        'channel',
        'severity',
        'first_response_minutes',
        'resolution_minutes',
        'ignores_business_hours',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ignores_business_hours' => 'boolean',
        ];
    }
}
