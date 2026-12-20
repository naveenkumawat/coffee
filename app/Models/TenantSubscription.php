<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantSubscription extends AbstractModel
{
    protected $fillable = [
        'tenant_id',
        'plan_id',
        'status',
        'billing_method',
        'starts_at',
        'ends_at',
        'trial_ends_at',
        'renewed_at',
        'notes',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'renewed_at' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
