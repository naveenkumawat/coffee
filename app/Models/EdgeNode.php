<?php

namespace App\Models;

class EdgeNode extends AbstractModel
{
    public const MAX_OFFLINE_HOURS = 120;

    protected $fillable = [
        'tenant_id',
        'outlet_id',
        'uuid',
        'status',
        'max_offline_hours',
        'next_seq',
        'disconnected_at',
        'last_sync_at',
    ];

    protected function casts(): array
    {
        return [
            'max_offline_hours' => 'integer',
            'next_seq' => 'integer',
            'disconnected_at' => 'datetime',
            'last_sync_at' => 'datetime',
        ];
    }

    public function isOffline(): bool
    {
        return $this->status === 'offline';
    }

    public function offlineHours(): int
    {
        if ($this->disconnected_at === null) {
            return 0;
        }

        return (int) $this->disconnected_at->diffInHours(now());
    }

    public function acceptsOfflineSales(): bool
    {
        return $this->isOffline() && $this->offlineHours() < (int) $this->max_offline_hours;
    }
}
