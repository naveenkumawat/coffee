<?php

namespace App\Services\Crm;

use App\Enums\OrderStatus;
use App\Models\CustomerCrmProfile;
use App\Models\Order;
use App\Models\User;
use App\Services\Loyalty\LoyaltyServiceInterface;
use App\Services\Recommendation\RecommendationServiceInterface;
use Illuminate\Support\Carbon;

class CrmService
{
    public function __construct(
        private LoyaltyServiceInterface $loyalty,
        private RecommendationServiceInterface $recommendations,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function customer360(User $customer): array
    {
        $profile = $this->refreshRfm($customer);
        $loyalty = $this->loyalty->customerPayload($customer, 5);
        $upsell = $this->recommendations->recommend(['context' => 'post_order'], $customer);

        return [
            'customer_id' => $customer->getKey(),
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'rfm' => [
                'recency_days' => $profile->rfm_recency_days,
                'frequency' => $profile->rfm_frequency,
                'monetary' => (string) $profile->rfm_monetary,
                'segment' => $profile->rfm_segment,
            ],
            'loyalty' => [
                'available_points' => $loyalty['available_points'],
                'tier' => $customer->loyaltyAccount?->tier ?? 'bronze',
            ],
            'upsell' => $upsell['items'],
        ];
    }

    public function refreshRfm(User $customer): CustomerCrmProfile
    {
        $orders = Order::query()
            ->where('customer_id', $customer->getKey())
            ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Rejected->value])
            ->get(['id', 'total_amount', 'placed_at', 'created_at']);

        $last = $orders->max(fn (Order $order) => $order->placed_at ?? $order->created_at);
        $recency = $last === null ? 999 : Carbon::parse($last)->diffInDays(now());
        $frequency = $orders->count();
        $monetary = $orders->reduce(
            fn (string $carry, Order $order): string => bcadd($carry, (string) $order->total_amount, 2),
            '0.00',
        );

        $segment = match (true) {
            $frequency === 0 => 'new',
            $recency > 60 => 'lapsed',
            $frequency >= 5 && bccomp($monetary, '50.00', 2) >= 0 => 'champion',
            default => 'regular',
        };

        return CustomerCrmProfile::query()->updateOrCreate(
            ['customer_id' => $customer->getKey()],
            [
                'rfm_recency_days' => (int) $recency,
                'rfm_frequency' => $frequency,
                'rfm_monetary' => $monetary,
                'rfm_segment' => $segment,
            ],
        );
    }
}
