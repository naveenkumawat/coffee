<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'name', 'email', 'phone', 'gstin', 'notes', 'is_active',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplierItem::class);
    }
}
