<?php

namespace App\Providers;

use App\Models\AddOn;
use App\Models\AddOnRecipeLine;
use App\Models\Product;
use App\Models\ProductAddOn;
use App\Models\ProductAddOnRecipeLine;
use App\Models\ProductCategory;
use App\Models\ProductFlavour;
use App\Models\ProductRating;
use App\Models\ProductTag;
use App\Models\ProductVariant;
use App\Models\ProductVariantAddOnRecipeLine;
use App\Models\Recipe;
use App\Observers\PublicCatalogCacheObserver;
use App\Services\Cart\CartServiceInterface;
use App\Services\Product\ProductCatalogServiceInterface;
use App\Services\WebsiteSetting\WebsiteSettingServiceInterface;
use App\Support\Tenant\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\DatabaseRefreshed;
use Illuminate\Http\Request;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Pagination\Paginator;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useTailwind();

        // Staff notification logs store channel "email"; Laravel's mail driver is "mail".
        $this->app->make(ChannelManager::class)->extend('email', function ($app) {
            return $app->make(MailChannel::class);
        });

        $this->configureRateLimiting();
        $this->configurePublicCatalogCacheInvalidation();
        $this->configureTenantQueueContext();

        Event::listen(DatabaseRefreshed::class, function (): void {
            app(ProductCatalogServiceInterface::class)->flushPublicCache();
        });

        View::composer('layouts.app', function ($view): void {
            $customer = auth('web')->user();
            $customerCartCount = 0;

            if ($customer?->hasRole('customer')) {
                $customerCartCount = app(CartServiceInterface::class)->count($customer);
            }

            $view->with('customerCartCount', $customerCartCount);
        });

        View::composer([
            'internal.layouts.auth',
            'internal.layouts.default',
            'internal.includes.partials.header',
            'internal.includes.partials.sidebar',
            'internal.includes.partials.footer',
        ], function ($view): void {
            $content = app(WebsiteSettingServiceInterface::class)->customerContent();
            $branding = $content['branding'] ?? [];

            $view->with('cafeBrand', [
                'name' => (string) ($branding['name'] ?? config('app.name')),
                'tagline' => $branding['tagline'] ?? null,
                'logo_url' => $branding['logo_url'] ?? null,
                'favicon_url' => null,
            ]);
        });

        View::composer([
            'internal.includes.partials.header',
            'internal.partials.operational-notification-ui',
        ], function ($view): void {
            $user = auth('admin')->user();
            $staffNotifications = collect();
            $staffUnreadCount = 0;

            if ($user) {
                $staffNotifications = $user->notifications()
                    ->latest()
                    ->limit(12)
                    ->get();
                $staffUnreadCount = $user->unreadNotifications()->count();
            }

            $view->with([
                'staffNotifications' => $staffNotifications,
                'staffUnreadCount' => $staffUnreadCount,
            ]);
        });
    }

    protected function configurePublicCatalogCacheInvalidation(): void
    {
        $observer = PublicCatalogCacheObserver::class;

        Product::observe($observer);
        ProductVariant::observe($observer);
        ProductCategory::observe($observer);
        ProductFlavour::observe($observer);
        ProductTag::observe($observer);
        ProductRating::observe($observer);
        Recipe::observe($observer);
        AddOn::observe($observer);
        AddOnRecipeLine::observe($observer);
        ProductAddOn::observe($observer);
        ProductAddOnRecipeLine::observe($observer);
        ProductVariantAddOnRecipeLine::observe($observer);
    }

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('customer-auth', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('customer-password', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('payment-proof', function (Request $request) {
            return Limit::perMinute(10)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('product-rating', function (Request $request) {
            return Limit::perMinute(20)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('behaviour-events', function (Request $request) {
            $limit = max(10, (int) config('coffee.behaviour.rate_limit_per_minute', 60));
            $visitor = (string) $request->input('visitor_key', '');
            $key = $request->user()?->getAuthIdentifier()
                ?? ($visitor !== '' ? 'visitor:'.$visitor : $request->ip());

            return Limit::perMinute($limit)->by((string) $key);
        });
    }

    protected function configureTenantQueueContext(): void
    {
        Queue::createPayloadUsing(function (): array {
            return [
                'tenantId' => app(TenantContext::class)->id(),
                'outletId' => app(TenantContext::class)->outletId(),
            ];
        });

        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            $payload = $event->job->payload();
            $tenantId = isset($payload['tenantId']) ? (int) $payload['tenantId'] : null;
            $outletId = isset($payload['outletId']) ? (int) $payload['outletId'] : null;
            app(TenantContext::class)->set($tenantId ?: app(TenantContext::class)->defaultId(), $outletId ?: null);
        });
    }
}
