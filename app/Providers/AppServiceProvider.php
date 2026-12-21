<?php

namespace App\Providers;

use App\Contracts\WhatsApp\WhatsAppProviderInterface;
use App\Events\FinancialTransactionRecorded;
use App\Events\MerchantApplicationSubmitted;
use App\Events\OrderSubmitted;
use App\Events\OrderWorkflowUpdated;
use App\Models\User;
use App\Policies\AccountPolicy;
use App\Services\NotificationService;
use App\Services\WhatsApp\UnconfiguredWhatsAppProvider;
use App\Support\Permissions;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(WhatsAppProviderInterface::class, UnconfiguredWhatsAppProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::defaultView('vendor.pagination.site');
        Paginator::defaultSimpleView('vendor.pagination.simple-site');
        Gate::policy(User::class, AccountPolicy::class);
        foreach (Permissions::keys() as $key) {
            Gate::define($key, fn ($user) => Permissions::allows($user, $key));
        }

        RateLimiter::for('account-login', function (Request $request) {
            $username = $request->input('username');
            $identity = is_string($username) ? hash('sha256', strtolower(trim($username))) : 'invalid';

            return [
                Limit::perMinute(20)->by('login-ip:'.$request->ip()),
                Limit::perMinute(5)->by('login:'.$identity.':'.$request->ip()),
            ];
        });
        RateLimiter::for('merchant-registration', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('public-search', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('public-coupon', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('public-cart', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('checkout-submit', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        Event::listen(OrderSubmitted::class, fn (OrderSubmitted $e) => app(NotificationService::class)->handleOrderSubmitted($e));
        Event::listen(OrderWorkflowUpdated::class, fn (OrderWorkflowUpdated $e) => app(NotificationService::class)->handleOrderWorkflowUpdated($e));
        Event::listen(FinancialTransactionRecorded::class, fn (FinancialTransactionRecorded $e) => app(NotificationService::class)->handleFinancialTransaction($e));
        Event::listen(MerchantApplicationSubmitted::class, fn (MerchantApplicationSubmitted $e) => app(NotificationService::class)->handleMerchantApplication($e));
    }
}
