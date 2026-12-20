<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends AbstractModel
{
    protected $fillable = ['tenant_id', 'memo', 'idempotency_key', 'posted_at'];

    protected function casts(): array
    {
        return ['posted_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }
}
