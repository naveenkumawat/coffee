<?php

namespace App\Models;

class Plan extends AbstractModel
{
    protected static bool $tenantScoped = false;

    protected $fillable = [
        'name',
        'slug',
        'features',
        'is_active',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'features' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
