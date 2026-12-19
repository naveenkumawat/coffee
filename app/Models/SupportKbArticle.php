<?php

namespace App\Models;

class SupportKbArticle extends AbstractModel
{
    protected static bool $tenantScoped = false;

    protected $fillable = [
        'tenant_id',
        'audience',
        'slug',
        'title',
        'body',
        'is_published',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
        ];
    }
}
