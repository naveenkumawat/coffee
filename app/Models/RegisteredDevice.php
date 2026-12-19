<?php

namespace App\Models;

class RegisteredDevice extends AbstractModel
{
    protected $fillable = [
        'tenant_id',
        'outlet_id',
        'name',
        'token_hash',
        'status',
        'last_seen_at',
        'revoked_at',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && $this->revoked_at === null;
    }
}
