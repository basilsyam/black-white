<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\DeliveryRegionController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OfferController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\OrderStatusController;
use App\Http\Controllers\Admin\OutboundMessageController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductImageController;
use App\Http\Controllers\Admin\RefundController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SearchSuggestionController;
use App\Http\Controllers\Admin\TransferAccountController;
use App\Http\Controllers\AdminAccountsController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CouponController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\SearchController;
use App\Services\BannerService;
use App\Support\StorefrontSeo;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

Route::get('/', fn (BannerService $banners) => view('home', [
    'banners' => Schema::hasTable('banners') ? $banners->activeBanners() : collect(),
]))->middleware('cache.headers:private;no_store')->name('home');
Route::get('/sitemap.xml', [StorefrontSeo::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', fn () => response(
    "User-agent: *\nDisallow: /admin\nDisallow: /checkout\nDisallow: /cart\nDisallow: /orders\nDisallow: /profile\nDisallow: /login\nDisallow: /merchant\nSitemap: ".rtrim(config('app.url'), '/')."/sitemap.xml\n",
    200,
    ['Content-Type' => 'text/plain; charset=UTF-8']
))->name('robots');
Route::post('/locale', LocaleController::class)->name('locale.update');

Route::middleware(['cache.headers:private;no_store'])->group(function () {
    Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
    Route::get('/wishlist', [CartController::class, 'wishlist'])->name('wishlist.index');
    Route::post('/cart/quote', [CartController::class, 'quote'])
        ->middleware('throttle:public-cart')
        ->name('cart.quote');
    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::post('/checkout', [CheckoutController::class, 'store'])
        ->middleware('throttle:checkout-submit')
        ->name('checkout.store');
    Route::get('/orders/{order}/success', [CheckoutController::class, 'success'])
        ->middleware('signed')
        ->name('orders.success');
});

Route::middleware(['cache.headers:private;no_store', 'throttle:public-coupon'])->post('/coupons/validate', [CouponController::class, 'validate'])
    ->name('coupons.validate');

Route::middleware(['cache.headers:private;no_store', 'throttle:public-search'])->prefix('search')->name('search.')->group(function () {
    Route::get('/suggestions', [SearchController::class, 'suggestions'])->name('suggestions');
    Route::get('/autocomplete', [SearchController::class, 'autocomplete'])->name('autocomplete');
});

Route::middleware(['cache.headers:private;no_store'])->prefix('catalog')->name('catalog.')->group(function () {
    Route::get('/', [CatalogController::class, 'index'])->name('index');
    Route::get('/perfumes', [CatalogController::class, 'index'])->defaults('collection', 'perfumes')->name('perfumes');
    Route::get('/bakhoor', [CatalogController::class, 'index'])->defaults('collection', 'bakhoor')->name('bakhoor');
    Route::get('/gift-boxes', [CatalogController::class, 'index'])->defaults('collection', 'gift_boxes')->name('gift_boxes');
    Route::get('/new-arrivals', [CatalogController::class, 'index'])->defaults('collection', 'new_arrivals')->name('new_arrivals');
    Route::get('/coming-soon', [CatalogController::class, 'index'])->defaults('collection', 'coming_soon')->name('coming_soon');
    Route::get('/best-sellers', [CatalogController::class, 'index'])->defaults('collection', 'best_sellers')->name('best_sellers');
    Route::get('/offers', [CatalogController::class, 'index'])->defaults('collection', 'offers')->name('offers');
    Route::get('/daily-offers', [CatalogController::class, 'index'])->defaults('collection', 'daily_offers')->name('daily_offers');
    Route::get('/brands', [CatalogController::class, 'brands'])->name('brands');
    Route::get('/brands/{brand}', [CatalogController::class, 'brand'])->name('brand');
    Route::get('/products/{product}', [CatalogController::class, 'show'])->name('product');
});

Route::middleware(['cache.headers:private;no_store', 'guest'])->group(function () {
    Route::view('/login', 'accounts.login')->name('login');
    Route::post('/login', [AccountController::class, 'login'])->middleware('throttle:account-login')->name('login.store');
    Route::view('/merchant/register', 'accounts.register')->name('merchant.register');
    Route::post('/merchant/register', [AccountController::class, 'register'])->middleware('throttle:merchant-registration')->name('merchant.register.store');
});

Route::middleware(['cache.headers:private;no_store', 'auth'])->group(function () {
    Route::post('/logout', [AccountController::class, 'logout'])->name('logout');
    Route::get('/merchant/status', [AccountController::class, 'status'])->name('merchant.status');
    Route::view('/profile', 'accounts.profile')->name('profile');
    Route::patch('/profile', [AccountController::class, 'profile'])->name('profile.update');

    Route::prefix('admin')->name('admin.')->controller(AdminAccountsController::class)->group(function () {
        Route::get('/merchants', 'merchants')->name('merchants.index');
        Route::get('/merchants/{merchant}', 'merchant')->name('merchants.show');
        Route::post('/merchants/{merchant}/decision', 'decide')->name('merchants.decision');
        Route::patch('/merchants/{merchant}/activation', 'merchantActivation')->name('merchants.activation');
        Route::get('/employees', 'employees')->name('employees.index');
        Route::get('/employees/create', 'createEmployee')->name('employees.create');
        Route::post('/employees', 'storeEmployee')->name('employees.store');
        Route::get('/employees/{employee}', 'employee')->name('employees.show');
        Route::patch('/employees/{employee}', 'updateEmployee')->name('employees.update');
        Route::patch('/employees/{employee}/activation', 'employeeActivation')->name('employees.activation');
        Route::patch('/employees/{employee}/permissions', 'updateGrants')->name('employees.permissions');
        Route::get('/audit', 'audit')->name('audit.index');
    });

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/brands', [BrandController::class, 'index'])->name('brands.index');
        Route::get('/brands/create', [BrandController::class, 'create'])->name('brands.create');
        Route::post('/brands', [BrandController::class, 'store'])->name('brands.store');
        Route::get('/brands/{brand}/edit', [BrandController::class, 'edit'])->name('brands.edit');
        Route::patch('/brands/{brand}', [BrandController::class, 'update'])->name('brands.update');
        Route::post('/brands/{brand}/archive', [BrandController::class, 'archive'])->name('brands.archive');
        Route::post('/brands/{brand}/restore', [BrandController::class, 'restore'])->name('brands.restore');

        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::get('/categories/create', [CategoryController::class, 'create'])->name('categories.create');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::get('/categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
        Route::patch('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::post('/categories/{category}/archive', [CategoryController::class, 'archive'])->name('categories.archive');
        Route::post('/categories/{category}/restore', [CategoryController::class, 'restore'])->name('categories.restore');

        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::patch('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::patch('/products/{product}/publish', [ProductController::class, 'publish'])->name('products.publish');
        Route::post('/products/{product}/duplicate', [ProductController::class, 'duplicate'])->name('products.duplicate');
        Route::post('/products/{product}/archive', [ProductController::class, 'archive'])->name('products.archive');
        Route::post('/products/{product}/restore', [ProductController::class, 'restore'])->name('products.restore');

        Route::post('/products/{product}/variants', [ProductController::class, 'storeVariant'])->name('products.variants.store');
        Route::patch('/variants/{variant}', [ProductController::class, 'updateVariant'])->name('variants.update');
        Route::delete('/variants/{variant}', [ProductController::class, 'destroyVariant'])->name('variants.destroy');

        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::post('/inventory/{variant}/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');
        Route::get('/inventory/history', [InventoryController::class, 'history'])->name('inventory.history');

        Route::post('/products/{product}/images', [ProductImageController::class, 'store'])->name('products.images.store');
        Route::patch('/products/{product}/images/{image}/primary', [ProductImageController::class, 'setPrimary'])->name('products.images.primary');
        Route::patch('/products/{product}/images/reorder', [ProductImageController::class, 'reorder'])->name('products.images.reorder');
        Route::post('/images/{image}/replace', [ProductImageController::class, 'replace'])->name('images.replace');
        Route::delete('/images/{image}', [ProductImageController::class, 'destroy'])->name('images.destroy');

        Route::get('/banners', [BannerController::class, 'index'])->name('banners.index');
        Route::get('/banners/create', [BannerController::class, 'create'])->name('banners.create');
        Route::post('/banners', [BannerController::class, 'store'])->name('banners.store');
        Route::get('/banners/{banner}/edit', [BannerController::class, 'edit'])->name('banners.edit');
        Route::patch('/banners/{banner}', [BannerController::class, 'update'])->name('banners.update');
        Route::patch('/banners/{banner}/toggle', [BannerController::class, 'toggle'])->name('banners.toggle');
        Route::patch('/banners/reorder', [BannerController::class, 'reorder'])->name('banners.reorder');
        Route::post('/banners/{banner}/archive', [BannerController::class, 'archive'])->name('banners.archive');
        Route::post('/banners/{banner}/restore', [BannerController::class, 'restore'])->name('banners.restore');

        Route::get('/search-suggestions', [SearchSuggestionController::class, 'index'])->name('suggestions.index');
        Route::post('/search-suggestions', [SearchSuggestionController::class, 'store'])->name('suggestions.store');
        Route::patch('/search-suggestions/{suggestion}', [SearchSuggestionController::class, 'update'])->name('suggestions.update');
        Route::delete('/search-suggestions/{suggestion}', [SearchSuggestionController::class, 'destroy'])->name('suggestions.destroy');

        Route::get('/offers', [OfferController::class, 'index'])->name('offers.index');
        Route::get('/offers/create', [OfferController::class, 'create'])->name('offers.create');
        Route::post('/offers/preview', [OfferController::class, 'preview'])->name('offers.preview');
        Route::post('/offers', [OfferController::class, 'store'])->name('offers.store');
        Route::get('/offers/history', [OfferController::class, 'history'])->name('offers.history');
        Route::get('/offers/{offer}', [OfferController::class, 'show'])->name('offers.show');
        Route::get('/offers/{offer}/edit', [OfferController::class, 'edit'])->name('offers.edit');
        Route::patch('/offers/{offer}', [OfferController::class, 'update'])->name('offers.update');
        Route::post('/offers/{offer}/stop', [OfferController::class, 'stop'])->name('offers.stop');

        Route::get('/coupons', [AdminCouponController::class, 'index'])->name('coupons.index');
        Route::get('/coupons/create', [AdminCouponController::class, 'create'])->name('coupons.create');
        Route::post('/coupons', [AdminCouponController::class, 'store'])->name('coupons.store');
        Route::get('/coupons/{coupon}', [AdminCouponController::class, 'show'])->name('coupons.show');
        Route::get('/coupons/{coupon}/edit', [AdminCouponController::class, 'edit'])->name('coupons.edit');
        Route::patch('/coupons/{coupon}', [AdminCouponController::class, 'update'])->name('coupons.update');
        Route::post('/coupons/{coupon}/activate', [AdminCouponController::class, 'activate'])->name('coupons.activate');
        Route::post('/coupons/{coupon}/deactivate', [AdminCouponController::class, 'deactivate'])->name('coupons.deactivate');
        Route::post('/coupons/{coupon}/archive', [AdminCouponController::class, 'archive'])->name('coupons.archive');

        Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/create', [AdminOrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [AdminOrderController::class, 'store'])->name('orders.store');
        Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{order}/confirm', [AdminOrderController::class, 'confirm'])->name('orders.confirm');
        Route::post('/orders/{order}/transition', [AdminOrderController::class, 'transition'])->name('orders.transition');
        Route::post('/orders/{order}/cancel', [AdminOrderController::class, 'cancel'])->name('orders.cancel');
        Route::post('/orders/{order}/reconfirm', [AdminOrderController::class, 'reconfirm'])->name('orders.reconfirm');
        Route::post('/orders/{order}/contact', [AdminOrderController::class, 'contact'])->name('orders.contact');
        Route::post('/orders/{order}/notes', [AdminOrderController::class, 'addNote'])->name('orders.notes.store');
        Route::post('/orders/{order}/financial-review', [AdminOrderController::class, 'requestFinancialReview'])->name('orders.financial_review');
        Route::patch('/orders/{order}/customer', [AdminOrderController::class, 'updateCustomer'])->name('orders.customer.update');
        Route::patch('/orders/{order}/lines', [AdminOrderController::class, 'updateLines'])->name('orders.lines.update');

        Route::get('/order-statuses', [OrderStatusController::class, 'index'])->name('order-statuses.index');
        Route::post('/order-statuses', [OrderStatusController::class, 'store'])->name('order-statuses.store');
        Route::patch('/order-statuses/{orderStatus}', [OrderStatusController::class, 'update'])->name('order-statuses.update');
        Route::post('/order-statuses/{orderStatus}/archive', [OrderStatusController::class, 'archive'])->name('order-statuses.archive');

        Route::get('/transfer-accounts', [TransferAccountController::class, 'index'])->name('transfer-accounts.index');
        Route::get('/transfer-accounts/create', [TransferAccountController::class, 'create'])->name('transfer-accounts.create');
        Route::post('/transfer-accounts', [TransferAccountController::class, 'store'])->name('transfer-accounts.store');
        Route::get('/transfer-accounts/{transferAccount}/edit', [TransferAccountController::class, 'edit'])->name('transfer-accounts.edit');
        Route::patch('/transfer-accounts/{transferAccount}', [TransferAccountController::class, 'update'])->name('transfer-accounts.update');
        Route::patch('/transfer-accounts/{transferAccount}/toggle', [TransferAccountController::class, 'toggle'])->name('transfer-accounts.toggle');
        Route::post('/transfer-accounts/{transferAccount}/archive', [TransferAccountController::class, 'archive'])->name('transfer-accounts.archive');

        Route::post('/orders/{order}/payments', [PaymentController::class, 'store'])->name('orders.payments.store');
        Route::patch('/payments/{payment}', [PaymentController::class, 'update'])->name('payments.update');
        Route::post('/payments/{payment}/void', [PaymentController::class, 'void'])->name('payments.void');

        Route::post('/orders/{order}/refund-reviews', [RefundController::class, 'requestReview'])->name('orders.refund_reviews.store');
        Route::post('/refund-reviews/{review}/decide', [RefundController::class, 'decide'])->name('refund_reviews.decide');
        Route::post('/refund-reviews/{review}/complete', [RefundController::class, 'complete'])->name('refund_reviews.complete');
        Route::patch('/refunds/{refund}', [RefundController::class, 'correct'])->name('refunds.update');
        Route::get('/delivery-regions', [DeliveryRegionController::class, 'index'])->name('delivery-regions.index');
        Route::patch('/delivery-regions/{region}', [DeliveryRegionController::class, 'update'])->name('delivery-regions.update');

        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/poll', [NotificationController::class, 'poll'])->name('notifications.poll');
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read_all');
        Route::get('/notifications/preferences', [NotificationController::class, 'preferences'])->name('notifications.preferences');
        Route::patch('/notifications/preferences', [NotificationController::class, 'updatePreferences'])->name('notifications.preferences.update');

        Route::get('/outbound-messages', [OutboundMessageController::class, 'index'])->name('outbound-messages.index');
        Route::get('/outbound-messages/{outboundMessage}', [OutboundMessageController::class, 'show'])->name('outbound-messages.show');
        Route::post('/outbound-messages/{outboundMessage}/retry', [OutboundMessageController::class, 'retry'])->name('outbound-messages.retry');
        Route::post('/outbound-messages/{outboundMessage}/approve-historical', [OutboundMessageController::class, 'approveHistorical'])->name('outbound-messages.approve_historical');

        Route::get('/dashboard', [ReportController::class, 'dashboard'])->name('dashboard');
        Route::get('/reports/orders', [ReportController::class, 'orders'])->name('reports.orders');
        Route::get('/reports/orders/export', [ReportController::class, 'exportOrders'])->name('reports.orders.export');
        Route::get('/reports/sales', [ReportController::class, 'sales'])->name('reports.sales');
        Route::get('/reports/inventory', [ReportController::class, 'inventory'])->name('reports.inventory');
        Route::get('/reports/financial', [ReportController::class, 'financial'])->name('reports.financial');
        Route::get('/reports/financial/export', [ReportController::class, 'exportPayments'])->name('reports.financial.export');
        Route::get('/reports/promotions', [ReportController::class, 'promotions'])->name('reports.promotions');
        Route::get('/reports/employees', [ReportController::class, 'employees'])->name('reports.employees');

        Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('/backups', [BackupController::class, 'store'])->name('backups.store');
        Route::post('/backups/{backup}/verify', [BackupController::class, 'verify'])->name('backups.verify');
        Route::get('/backups/{backup}/download', [BackupController::class, 'download'])->name('backups.download');
        Route::delete('/backups/{backup}', [BackupController::class, 'destroy'])->name('backups.destroy');
        Route::post('/backups/{backup}/restore', [BackupController::class, 'restore'])->name('backups.restore');
    });
});
