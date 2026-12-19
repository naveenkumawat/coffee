<?php

namespace App\Models;

class AuditEvent extends AbstractModel
{
    protected $fillable = [
        'tenant_id',
        'outlet_id',
        'actor_type',
        'actor_id',
        'action',
        'subject_type',
        'subject_id',
        'payload',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }
}
