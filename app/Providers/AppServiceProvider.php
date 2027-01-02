<?php

namespace App\Providers;

use App\Events\FinancialTransactionRecorded;
use App\Events\MerchantApplicationSubmitted;
use App\Events\OrderSubmitted;
use App\Events\OrderWorkflowUpdated;
use App\Models\User;
use App\Policies\AccountPolicy;
use App\Services\NotificationService;
use App\Services\TelegramOrderNotificationService;
use App\Support\Permissions;
use App\Support\StorefrontLinks;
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
        $this->app->scoped(StorefrontLinks::class);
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

        RateLimiter::for('customer-registration', fn (Request $request) => Limit::perMinute(5)->by('cust-reg:'.$request->ip()));
        RateLimiter::for('customer-recovery-reset', fn (Request $request) => Limit::perMinute(10)->by('recovery-reset:'.$request->ip()));
        RateLimiter::for('staff-recovery-issue', fn (Request $request) => Limit::perMinute(10)->by('staff-recovery:'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('customer-password-change', fn (Request $request) => Limit::perMinute(6)->by('pw-change:'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('merchant-application', fn (Request $request) => Limit::perMinute(5)->by('merch-app:'.($request->user()?->id ?? $request->ip())));

        RateLimiter::for('order-tracking', fn (Request $request) => [
            Limit::perMinute(6)->by('tracking-ip:'.$request->ip()),
            Limit::perMinute(3)->by('tracking-pair:'.hash('sha256', strtoupper((string) $request->input('reference')).'|'.(string) $request->input('phone'))),
        ]);
        RateLimiter::for('merchant-registration', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('public-search', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('public-coupon', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('public-cart', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('checkout-submit', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('order-editor-read', fn (Request $request) => Limit::perMinute(60)->by('oe-read:'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('order-editor-preview', fn (Request $request) => Limit::perMinute(30)->by('oe-preview:'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('order-editor-apply', fn (Request $request) => Limit::perMinute(15)->by('oe-apply:'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('staff-login', function (Request $request) {
            $id = is_string($request->input('username')) ? hash('sha256', strtolower(trim($request->input('username')))) : 'invalid';

            return [
                Limit::perMinute(20)->by('staff-login-ip:'.$request->ip()),
                Limit::perMinute(5)->by('staff-login:'.$id.':'.$request->ip()),
            ];
        });
        RateLimiter::for('staff-forgot', function (Request $request) {
            $id = is_string($request->input('email')) ? hash('sha256', strtolower(trim($request->input('email')))) : 'invalid';

            return [
                Limit::perMinute(5)->by('staff-forgot-ip:'.$request->ip()),
                Limit::perHour(3)->by('staff-forgot:'.$id),
            ];
        });
        RateLimiter::for('staff-reset', fn (Request $request) => Limit::perMinute(10)->by('staff-reset:'.$request->ip()));
        RateLimiter::for('staff-totp', fn (Request $request) => Limit::perMinute(6)->by('staff-totp:'.($request->session()->get('staff_pending_totp_user_id') ?? $request->user()?->id ?? $request->ip())));

        Event::listen(OrderSubmitted::class, function (OrderSubmitted $e): void {
            app(NotificationService::class)->handleOrderSubmitted($e);
            app(TelegramOrderNotificationService::class)->enqueueNewOrder($e->orderId);
        });
        Event::listen(OrderWorkflowUpdated::class, fn (OrderWorkflowUpdated $e) => app(NotificationService::class)->handleOrderWorkflowUpdated($e));
        Event::listen(FinancialTransactionRecorded::class, fn (FinancialTransactionRecorded $e) => app(NotificationService::class)->handleFinancialTransaction($e));
        Event::listen(MerchantApplicationSubmitted::class, fn (MerchantApplicationSubmitted $e) => app(NotificationService::class)->handleMerchantApplication($e));
    }
}
