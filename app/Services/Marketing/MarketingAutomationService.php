<?php

namespace App\Services\Marketing;

use App\Models\Campaign;
use App\Models\Cart;
use App\Models\CustomerCrmProfile;
use App\Models\MarketingDispatch;
use App\Models\User;
use App\Services\Privacy\CustomerPrivacyService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class MarketingAutomationService
{
    public function __construct(
        private SimulatedMarketingAdapter $adapter,
        private CustomerPrivacyService $privacy,
    ) {}

    public function runBirthday(User $customer, ?Campaign $campaign = null): ?MarketingDispatch
    {
        return $this->dispatchIfConsented($customer, 'birthday', [
            'campaign_id' => $campaign?->getKey(),
            'template' => 'birthday',
        ]);
    }

    public function runAbandonedCart(User $customer): ?MarketingDispatch
    {
        $hasCart = Cart::query()->where('customer_id', $customer->getKey())->whereHas('items')->exists();
        if (! $hasCart) {
            return null;
        }

        return $this->dispatchIfConsented($customer, 'abandoned_cart', ['template' => 'abandoned_cart']);
    }

    public function runAnniversary(User $customer, ?Campaign $campaign = null): ?MarketingDispatch
    {
        return $this->dispatchIfConsented($customer, 'anniversary', [
            'campaign_id' => $campaign?->getKey(),
            'template' => 'anniversary',
        ]);
    }

    public function runWinBack(User $customer): ?MarketingDispatch
    {
        $profile = CustomerCrmProfile::query()->where('customer_id', $customer->getKey())->first();
        if ($profile === null || (int) $profile->rfm_recency_days < 60) {
            return null;
        }

        return $this->dispatchIfConsented($customer, 'winback', ['template' => 'winback']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function dispatchIfConsented(User $customer, string $kind, array $payload): MarketingDispatch
    {
        if (! $this->privacy->hasConsent($customer, 'marketing')) {
            throw ValidationException::withMessages(['consent' => 'Customer has not opted in to marketing.']);
        }

        return $this->adapter->dispatch(
            $customer,
            $kind,
            $payload,
            $kind.'-'.$customer->getKey().'-'.Carbon::now()->toDateString(),
        );
    }
}
