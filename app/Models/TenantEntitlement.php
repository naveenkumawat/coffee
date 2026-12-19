<?php

namespace App\Models;

class TenantEntitlement extends AbstractModel
{
    protected $fillable = [
        'tenant_id',
        'feature_key',
        'enabled',
        'limit_value',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'limit_value' => 'integer',
        ];
    }
}
