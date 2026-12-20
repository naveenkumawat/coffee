<?php

namespace App\Models;

use Database\Factories\OutletFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Outlet extends AbstractModel
{
    /** @use HasFactory<OutletFactory> */
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'name',
        'slug',
        'timezone',
        'is_primary',
        'is_active',
        'is_commissary',
        'brand_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'is_active' => 'boolean',
            'is_commissary' => 'boolean',
        ];
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(OutletMembership::class);
    }
}
