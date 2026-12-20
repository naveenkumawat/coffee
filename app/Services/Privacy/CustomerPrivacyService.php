<?php

namespace App\Services\Privacy;

use App\Models\CustomerConsent;
use App\Models\CustomerCrmProfile;
use App\Models\LoyaltyAccount;
use App\Models\StoreCreditAccount;
use App\Models\User;
use App\Services\Loyalty\LoyaltyServiceInterface;

class CustomerPrivacyService
{
    public function __construct(private LoyaltyServiceInterface $loyalty) {}

    public function recordConsent(User $customer, string $channel, bool $granted): CustomerConsent
    {
        return CustomerConsent::query()->updateOrCreate(
            ['customer_id' => $customer->getKey(), 'channel' => $channel],
            ['granted' => $granted, 'recorded_at' => now()],
        );
    }

    public function hasConsent(User $customer, string $channel = 'marketing'): bool
    {
        return CustomerConsent::query()
            ->where('customer_id', $customer->getKey())
            ->where('channel', $channel)
            ->where('granted', true)
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    public function export(User $customer): array
    {
        $this->loyalty->ensureAccount($customer);

        return [
            'customer' => $customer->only(['id', 'name', 'email', 'phone']),
            'consents' => CustomerConsent::query()->where('customer_id', $customer->getKey())->get(['channel', 'granted', 'recorded_at'])->toArray(),
            'loyalty' => LoyaltyAccount::query()->where('customer_id', $customer->getKey())->first()?->only(['available_points', 'tier', 'lifetime_earned_points']),
            'store_credit' => StoreCreditAccount::query()->where('customer_id', $customer->getKey())->get(['kind', 'balance'])->toArray(),
            'crm' => CustomerCrmProfile::query()->where('customer_id', $customer->getKey())->first()?->only(['rfm_segment', 'birthday']),
        ];
    }
}
