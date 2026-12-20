<?php

namespace App\Services\Menu;

use App\Models\ComboComponent;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ComboService
{
    public function attach(Product $combo, Product $component, int $quantity = 1): ComboComponent
    {
        return ComboComponent::query()->updateOrCreate(
            [
                'combo_product_id' => $combo->getKey(),
                'component_product_id' => $component->getKey(),
            ],
            ['quantity' => max(1, $quantity)],
        );
    }

    /**
     * @return Collection<int, ComboComponent>
     */
    public function explode(Product $combo): Collection
    {
        return ComboComponent::query()
            ->where('combo_product_id', $combo->getKey())
            ->get();
    }

    public function assertComponentsAvailable(Product $combo): void
    {
        $components = $this->explode($combo);
        if ($components->isEmpty()) {
            throw ValidationException::withMessages(['combo' => 'Combo has no components.']);
        }

        foreach ($components as $line) {
            $product = Product::query()->find($line->component_product_id);
            if ($product === null || ! $product->is_available || ! $product->is_active) {
                throw ValidationException::withMessages([
                    'combo' => 'A combo component is unavailable.',
                ]);
            }
        }
    }
}
