<?php

namespace App\Services\Tenant;

use App\Models\Brand;
use App\Models\Outlet;
use Illuminate\Support\Str;

class FranchiseService
{
    public function createBrand(string $name, ?string $slug = null): Brand
    {
        return Brand::query()->create([
            'name' => $name,
            'slug' => Str::slug($slug ?: $name),
        ]);
    }

    public function assignOutlet(Brand $brand, Outlet $outlet): Outlet
    {
        $outlet->forceFill(['brand_id' => $brand->getKey()])->save();

        return $outlet->fresh() ?? $outlet;
    }
}
