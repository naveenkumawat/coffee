<?php

namespace App\Services\Menu;

use App\Models\ChannelListing;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class ChannelMenuService
{
    /**
     * @param  array<string, mixed>  $attrs
     */
    public function upsert(Product $product, string $channel, array $attrs): ChannelListing
    {
        return ChannelListing::query()->updateOrCreate(
            [
                'product_id' => $product->getKey(),
                'channel' => $channel,
                'outlet_id' => $attrs['outlet_id'] ?? 1,
            ],
            [
                'price' => number_format((float) ($attrs['price'] ?? '0'), 2, '.', ''),
                'is_available' => (bool) ($attrs['is_available'] ?? true),
                'weekdays' => $attrs['weekdays'] ?? null,
                'daily_starts_at' => $attrs['daily_starts_at'] ?? null,
                'daily_ends_at' => $attrs['daily_ends_at'] ?? null,
            ],
        );
    }

    public function priceFor(Product $product, string $channel, ?int $outletId = 1): string
    {
        $listing = $this->listing($product, $channel, $outletId);
        if ($listing === null) {
            $variant = $product->variants()->orderBy('id')->first();

            return number_format((float) ($variant?->price ?? '0'), 2, '.', '');
        }

        return (string) $listing->price;
    }

    public function isAvailable(Product $product, string $channel, ?CarbonImmutable $at = null, ?int $outletId = 1): bool
    {
        $listing = $this->listing($product, $channel, $outletId);
        if ($listing === null) {
            return (bool) $product->is_available;
        }

        if (! $listing->is_available) {
            return false;
        }

        $at ??= CarbonImmutable::now();
        $weekdays = $listing->weekdays;
        if (is_array($weekdays) && $weekdays !== [] && ! in_array((int) $at->dayOfWeekIso, $weekdays, true)) {
            return false;
        }

        if ($listing->daily_starts_at && $at->format('H:i:s') < (string) $listing->daily_starts_at) {
            return false;
        }

        if ($listing->daily_ends_at && $at->format('H:i:s') > (string) $listing->daily_ends_at) {
            return false;
        }

        return true;
    }

    public function assertAvailable(Product $product, string $channel, ?int $outletId = 1): void
    {
        if (! $this->isAvailable($product, $channel, null, $outletId)) {
            throw ValidationException::withMessages(['channel' => 'Product is not available on this channel.']);
        }
    }

    protected function listing(Product $product, string $channel, ?int $outletId): ?ChannelListing
    {
        return ChannelListing::query()
            ->where('product_id', $product->getKey())
            ->where('channel', $channel)
            ->where('outlet_id', $outletId)
            ->first();
    }
}
