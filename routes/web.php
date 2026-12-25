<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\CustomerController as AdminCustomerController;
use App\Http\Controllers\Admin\DeliveryRegionController;
use App\Http\Controllers\Admin\HomePicksController;
use App\Http\Controllers\Admin\HomePriceFilterController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\MerchantQueueController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OfferController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\OrderStatusController;
use App\Http\Controllers\Admin\OutboundMessageController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductImageController;
use App\Http\Controllers\Admin\PromotionalOfferController as AdminPromotionalOfferController;
use App\Http\Controllers\Admin\RefundController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ReturnInquiryController;
use App\Http\Controllers\Admin\SearchSuggestionController;
use App\Http\Controllers\Admin\StorefrontLinksController;
use App\Http\Controllers\Admin\TransferAccountController;
use App\Http\Controllers\Admin\WholesaleSettingsController;
use App\Http\Controllers\AdminAccountsController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CouponController;
use App\Http\Controllers\CustomerAccountController;
use App\Http\Controllers\CustomerPasswordRecoveryController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MerchantApplicationController;
use App\Http\Controllers\OrderInvoiceController;
use App\Http\Controllers\OrderTrackingController;
use App\Http\Controllers\PromotionalOfferController;
use App\Http\Controllers\SearchController;
use App\Models\Product;
use App\Services\BannerService;
use App\Services\CatalogService;
use App\Services\HomePicksService;
use App\Services\HomePriceFilterService;
use App\Services\PromotionalOfferStorefrontService;
use App\Support\PricingAudience;
use App\Support\RequestSchema;
use App\Support\StorefrontSeo;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;

Route::get('/', function (
    BannerService $banners,
    CatalogService $catalog,
    PricingAudience $pricing,
    HomePicksService $picks,
    HomePriceFilterService $priceService,
    PromotionalOfferStorefrontService $promoOffers
) {
    $activeBanners = RequestSchema::hasTable('banners') ? $banners->activeBanners() : collect();
    $audience = $pricing->resolve(request()->user());
    $sections = [];
    $hasProducts = RequestSchema::hasTable('products');
    $canLoad = $hasProducts && RequestSchema::hasColumn('products', 'is_featured_home');
    foreach (['gift_boxes', 'bakhoor'] as $collection) {
        $sections[$collection] = [
            'items' => $canLoad ? $catalog->storefrontQuery([], $collection, $audience)->where('is_featured_home', true)->limit(24)->get()
                ->map(fn ($product) => $catalog->presentProduct($product, $audience)) : collect(),
            'banner' => $activeBanners->first(fn ($banner) => $banner->destination_type === 'collection' && $banner->destination_value === $collection),
        ];
    }

    $homePicks = $picks->storefrontItems($audience, 12, 0);

    $f09Gender = in_array(request()->query('f09_gender'), Product::PERFUME_GENDERS, true)
        ? request()->query('f09_gender')
        : 'men';
    $f09Page = max(1, request()->integer('f09_page', 1));
    $f09Paginator = $hasProducts && RequestSchema::hasColumn('products', 'perfume_gender')
        ? $catalog->storefrontQuery(['perfume_gender' => $f09Gender, 'sort' => 'newest_created'], 'perfumes', $audience)
            ->paginate(12, ['*'], 'f09_page', $f09Page)
        : new LengthAwarePaginator([], 0, 12);
    $f09Items = $f09Paginator->getCollection()->map(fn ($product) => $catalog->presentProduct($product, $audience));

    $activePriceFilters = $priceService->activeFilters();
    $f10Selected = $activePriceFilters->firstWhere('id', request()->integer('f10_filter'))
        ?? $priceService->defaultActiveFilter($activePriceFilters);
    $f10Page = max(1, request()->integer('f10_page', 1));
    $f10Paginator = ($f10Selected !== null && $hasProducts)
        ? $catalog->priceBracketQuery($f10Selected->threshold_agorot, $audience)
            ->paginate(12, ['*'], 'f10_page', $f10Page)
        : new LengthAwarePaginator([], 0, 12);
    $f10HasAny = $f10Selected !== null && $hasProducts
        ? ($f10Paginator->total() > 0 || $priceService->hasAnyQualifyingProduct($activePriceFilters, $audience))
        : false;
    $f10Items = $f10Paginator->getCollection()->map(fn ($product) => $catalog->presentProduct($product, $audience));

    $promoEnabled = (bool) config('promotions.storefront_enabled', true);
    $homePromotionalOffers = ($promoEnabled && RequestSchema::hasTable('promotional_offers'))
        ? $promoOffers->homeOffers($audience, 6)
        : collect();

    return response()->view('home', [
        'banners' => $activeBanners,
        'sections' => $sections,
        'homeOffers' => $catalog->homeOfferItems($audience),
        'offerBoundary' => $catalog->homeOfferBoundary($audience),
        'promotionalOffersEnabled' => $promoEnabled,
        'homePromotionalOffers' => $homePromotionalOffers,
        'currentAudience' => $audience,
        'homePicks' => $homePicks,
        'homePerfumes' => [
            'gender' => $f09Gender,
            'items' => $f09Items,
            'paginator' => $f09Paginator,
            'per_page' => 12,
        ],
        'homePrice' => [
            'filters' => $activePriceFilters,
            'selected' => $f10Selected,
            'items' => $f10Items,
            'paginator' => $f10Paginator,
            'has_any' => $f10HasAny,
            'per_page' => 12,
        ],
    ])->header('Vary', 'Cookie');
})->middleware('cache.headers:private;no_store')->name('home');
Route::get('/sitemap.xml', [StorefrontSeo::class, 'sitemap'])->name('sitemap');
foreach (['about', 'returns', 'privacy', 'terms', 'contact'] as $page) {
    Route::view('/info/'.$page, 'info.page', ['page' => $page])->name('info.'.$page);
}
Route::get('/robots.txt', fn () => response(
    "User-agent: *\nDisallow: /admin\nDisallow: /checkout\nDisallow: /cart\nDisallow: /orders\nDisallow: /profile\nDisallow: /account\nDisallow: /login\nDisallow: /register\nDisallow: /forgot-password\nDisallow: /password\nDisallow: /merchant\nDisallow: /search\nSitemap: ".rtrim(config('app.url'), '/')."/sitemap.xml\n",
    200,
    ['Content-Type' => 'text/plain; charset=UTF-8']
))->name('robots');
Route::post('/locale', LocaleController::class)->name('locale.update');
Route::get('/__demo-health', function () {
    abort_unless(app()->environment('local') && config('database.default') === 'sqlite'
        && basename(str_replace('\\', '/', (string) config('database.connections.sqlite.database'))) === 'f05-preview.sqlite', 404);

    return response()->json(['isolated_preview' => true])->header('Cache-Control', 'no-store');
});

Route::middleware(['cache.headers:private;no_store'])->group(function () {
    Route::get('/promotional-offers', [PromotionalOfferController::class, 'index'])->name('promotional-offers.index');
    Route::get('/promotional-offers/{promotionalOffer}', [PromotionalOfferController::class, 'show'])
        ->whereNumber('promotionalOffer')
        ->name('promotional-offers.show');
    Route::get('/orders/track', [OrderTrackingController::class, 'index'])->name('orders.track');
    Route::get('/orders/track/poll', [OrderTrackingController::class, 'poll'])->name('orders.track.poll');
    Route::get('/orders/track/print', [OrderTrackingController::class, 'print'])->name('orders.track.print');
    Route::post('/orders/track', [OrderTrackingController::class, 'lookup'])->middleware('throttle:order-tracking')->name('orders.track.lookup');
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
    Route::get('/orders/{order}/invoice', [OrderInvoiceController::class, 'guestShow'])
        ->middleware('signed')
        ->name('orders.invoice');
    Route::get('/merchant/apply', [MerchantApplicationController::class, 'index'])->name('merchant.apply');
    Route::post('/merchant/apply', [MerchantApplicationController::class, 'store'])
        ->middleware(['auth', 'throttle:merchant-application'])
        ->name('merchant.apply.store');
    Route::post('/merchant/profile-change', [MerchantApplicationController::class, 'storeProfileChange'])
        ->middleware(['auth', 'throttle:merchant-application'])
        ->name('merchant.profile_change.store');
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
    Route::get('/home-offers', [CatalogController::class, 'homeOffers'])->name('home_offers');
    Route::get('/home-picks', [CatalogController::class, 'homePicks'])->name('home_picks');
    Route::get('/home-perfumes', [CatalogController::class, 'homePerfumes'])->name('home_perfumes');
    Route::get('/home-price-products', [CatalogController::class, 'homePriceProducts'])->name('home_price_products');
    Route::get('/daily-offers', [CatalogController::class, 'index'])->defaults('collection', 'daily_offers')->name('daily_offers');
    Route::get('/brands', [CatalogController::class, 'brands'])->name('brands');
    Route::get('/brands/{brand}', [CatalogController::class, 'brand'])->name('brand');
    Route::get('/products/{product}', [CatalogController::class, 'show'])->name('product');
    Route::get('/products/{product}/related', [CatalogController::class, 'related'])->name('product.related');
    Route::get('/products/slug/{slug}', [CatalogController::class, 'slug'])->name('product.slug');
});

Route::middleware(['cache.headers:private;no_store', 'guest'])->group(function () {
    Route::view('/login', 'accounts.login')->name('login');
    Route::post('/login', [AccountController::class, 'login'])->middleware('throttle:account-login')->name('login.store');
    Route::view('/register', 'accounts.customer-register')->name('register');
    Route::post('/register', [AccountController::class, 'registerCustomer'])->middleware('throttle:customer-registration')->name('register.store');
    Route::get('/forgot-password', [CustomerPasswordRecoveryController::class, 'showForgot'])->name('password.forgot');
    Route::get('/password/reset/{token}', [CustomerPasswordRecoveryController::class, 'exchangeToken'])
        ->middleware('throttle:customer-recovery-reset')
        ->name('password.reset.token');
    Route::get('/password/reset', [CustomerPasswordRecoveryController::class, 'showReset'])->name('password.reset.form');
    Route::post('/password/reset', [CustomerPasswordRecoveryController::class, 'reset'])
        ->middleware('throttle:customer-recovery-reset')
        ->name('password.reset.store');
    Route::view('/merchant/register', 'accounts.register')->name('merchant.register');
    Route::post('/merchant/register', [AccountController::class, 'register'])->middleware('throttle:merchant-registration')->name('merchant.register.store');
});

Route::middleware(['cache.headers:private;no_store', 'auth'])->group(function () {
    Route::post('/logout', [AccountController::class, 'logout'])->name('logout');
    Route::get('/merchant/status', [AccountController::class, 'status'])->name('merchant.status');
    Route::view('/profile', 'accounts.profile')->name('profile');
    Route::patch('/profile', [AccountController::class, 'profile'])->name('profile.update');

    Route::prefix('account')->name('account.')->controller(CustomerAccountController::class)->group(function () {
        Route::get('/', 'overview')->name('overview');
        Route::get('/orders', 'orders')->name('orders');
        Route::get('/orders/{order}', [OrderTrackingController::class, 'showOwned'])->name('orders.show');
        Route::get('/orders/{order}/invoice', [OrderInvoiceController::class, 'accountShow'])->name('orders.invoice');
        Route::post('/orders/{order}/reorder', 'reorder')->name('orders.reorder');
        Route::get('/profile', 'profile')->name('profile');
        Route::patch('/profile', 'updateProfile')->name('profile.update');
        Route::post('/addresses', 'storeAddress')->name('addresses.store');
        Route::patch('/addresses/{address}', 'updateAddress')->name('addresses.update');
        Route::post('/addresses/{address}/default', 'setDefaultAddress')->name('addresses.default');
        Route::delete('/addresses/{address}', 'destroyAddress')->name('addresses.destroy');
        Route::get('/favorites', 'favorites')->name('favorites');
        Route::post('/wishlist/{product}', 'toggleWishlist')->name('wishlist.toggle');
        Route::delete('/wishlist/{product}', 'removeWishlist')->name('wishlist.remove');
        Route::post('/sync-guest-state', 'syncGuestState')->name('sync_guest_state');
        Route::get('/password', 'showPassword')->name('password');
        Route::patch('/password', 'updatePassword')->middleware('throttle:customer-password-change')->name('password.update');
    });

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/customers', [AdminCustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/{customer}', [AdminCustomerController::class, 'show'])->name('customers.show');
        Route::patch('/customers/{customer}', [AdminCustomerController::class, 'update'])->name('customers.update');
        Route::patch('/customers/{customer}/activation', [AdminCustomerController::class, 'setActivation'])->name('customers.activation');
        Route::post('/customers/{customer}/recovery', [AdminCustomerController::class, 'issueRecovery'])
            ->middleware('throttle:staff-recovery-issue')
            ->name('customers.recovery');

        Route::get('/merchant-applications', [MerchantQueueController::class, 'index'])->name('merchant-applications.index');
        Route::get('/merchant-applications/{application}', [MerchantQueueController::class, 'show'])->name('merchant-applications.show');
        Route::post('/merchant-applications/{application}/decision', [MerchantQueueController::class, 'decide'])->name('merchant-applications.decide');
        Route::post('/merchants/{merchant}/suspend-entitlement', [MerchantQueueController::class, 'suspendEntitlement'])->name('merchants.suspend_entitlement');
        Route::post('/merchants/{merchant}/reactivate-entitlement', [MerchantQueueController::class, 'reactivateEntitlement'])->name('merchants.reactivate_entitlement');
        Route::post('/merchant-profile-changes/{change}/review', [MerchantQueueController::class, 'reviewProfileChange'])->name('merchant-profile-changes.review');

        Route::get('/wholesale-settings', [WholesaleSettingsController::class, 'index'])->name('wholesale-settings.index');
        Route::patch('/wholesale-settings', [WholesaleSettingsController::class, 'update'])->name('wholesale-settings.update');
    });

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
        Route::get('/storefront-links', [StorefrontLinksController::class, 'index'])->name('storefront-links.index');
        Route::patch('/storefront-links', [StorefrontLinksController::class, 'update'])->name('storefront-links.update');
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
        Route::post('/products/offer-preview', [ProductController::class, 'offerPreview'])->name('products.offer_preview');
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

        Route::get('/home-picks', [HomePicksController::class, 'index'])->name('picks.index');
        Route::get('/home-picks/picker', [HomePicksController::class, 'picker'])->name('picks.picker');
        Route::post('/home-picks', [HomePicksController::class, 'store'])->name('picks.store');
        Route::post('/home-picks/membership/{product}', [HomePicksController::class, 'setMembership'])->name('picks.membership');
        Route::post('/home-picks/reorder', [HomePicksController::class, 'reorder'])->name('picks.reorder');
        Route::post('/home-picks/move/{product}', [HomePicksController::class, 'move'])->name('picks.move');
        Route::delete('/home-picks/bulk', [HomePicksController::class, 'bulkDestroy'])->name('picks.bulk_destroy');
        Route::delete('/home-picks/{product}', [HomePicksController::class, 'destroy'])->name('picks.destroy');

        Route::get('/home-price-filters', [HomePriceFilterController::class, 'index'])->name('price-filters.index');
        Route::patch('/home-price-filters/section', [HomePriceFilterController::class, 'toggleSection'])->name('price-filters.section');
        Route::post('/home-price-filters', [HomePriceFilterController::class, 'store'])->name('price-filters.store');
        Route::post('/home-price-filters/reorder', [HomePriceFilterController::class, 'reorder'])->name('price-filters.reorder');
        Route::patch('/home-price-filters/{priceFilter}', [HomePriceFilterController::class, 'update'])->name('price-filters.update');
        Route::delete('/home-price-filters/{priceFilter}', [HomePriceFilterController::class, 'destroy'])->name('price-filters.destroy');

        Route::get('/search-suggestions', [SearchSuggestionController::class, 'index'])->name('suggestions.index');
        Route::post('/search-suggestions', [SearchSuggestionController::class, 'store'])->name('suggestions.store');
        Route::patch('/search-suggestions/{suggestion}', [SearchSuggestionController::class, 'update'])->name('suggestions.update');
        Route::delete('/search-suggestions/{suggestion}', [SearchSuggestionController::class, 'destroy'])->name('suggestions.destroy');

        Route::get('/offers', [OfferController::class, 'index'])->name('offers.index');
        Route::get('/offers/create', [OfferController::class, 'create'])->name('offers.create');
        Route::get('/offers/targets', [OfferController::class, 'targets'])->name('offers.targets');
        Route::post('/offers/preview', [OfferController::class, 'preview'])->name('offers.preview');
        Route::post('/offers', [OfferController::class, 'store'])->name('offers.store');
        Route::get('/offers/history', [OfferController::class, 'history'])->name('offers.history');
        Route::get('/offers/{offer}', [OfferController::class, 'show'])->name('offers.show');
        Route::get('/offers/{offer}/edit', [OfferController::class, 'edit'])->name('offers.edit');
        Route::get('/offers/{offer}/statistics', [OfferController::class, 'statistics'])->name('offers.statistics');
        Route::patch('/offers/{offer}', [OfferController::class, 'update'])->name('offers.update');
        Route::post('/offers/{offer}/stop', [OfferController::class, 'stop'])->name('offers.stop');
        Route::post('/offers/{offer}/duplicate', [OfferController::class, 'duplicate'])->name('offers.duplicate');
        Route::post('/offers/{offer}/resume', [OfferController::class, 'resume'])->name('offers.resume');

        Route::get('/promotional-offers', [AdminPromotionalOfferController::class, 'index'])->name('promotional-offers.index');
        Route::get('/promotional-offers/create', [AdminPromotionalOfferController::class, 'create'])->name('promotional-offers.create');
        Route::get('/promotional-offers/targets', [AdminPromotionalOfferController::class, 'targets'])->name('promotional-offers.targets');
        Route::post('/promotional-offers/preview', [AdminPromotionalOfferController::class, 'preview'])->name('promotional-offers.preview');
        Route::get('/promotional-offers/history', [AdminPromotionalOfferController::class, 'history'])->name('promotional-offers.history');
        Route::post('/promotional-offers', [AdminPromotionalOfferController::class, 'store'])->name('promotional-offers.store');
        Route::get('/promotional-offers/{promotionalOffer}', [AdminPromotionalOfferController::class, 'show'])->name('promotional-offers.show');
        Route::get('/promotional-offers/{promotionalOffer}/edit', [AdminPromotionalOfferController::class, 'edit'])->name('promotional-offers.edit');
        Route::patch('/promotional-offers/{promotionalOffer}', [AdminPromotionalOfferController::class, 'update'])->name('promotional-offers.update');
        Route::post('/promotional-offers/{promotionalOffer}/activate', [AdminPromotionalOfferController::class, 'activate'])->name('promotional-offers.activate');
        Route::post('/promotional-offers/{promotionalOffer}/pause', [AdminPromotionalOfferController::class, 'pause'])->name('promotional-offers.pause');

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
        Route::get('/orders/{order}/invoice', [OrderInvoiceController::class, 'adminShow'])->name('orders.invoice');
        Route::post('/orders/{order}/return-inquiries', [ReturnInquiryController::class, 'store'])->name('orders.return_inquiries.store');
        Route::post('/return-inquiries/{inquiry}/decision', [ReturnInquiryController::class, 'decide'])->name('return_inquiries.decide');
        Route::post('/return-inquiries/{inquiry}/inspect', [ReturnInquiryController::class, 'inspect'])->name('return_inquiries.inspect');
        Route::post('/return-inquiries/{inquiry}/items/{line}/replacement', [ReturnInquiryController::class, 'fulfillReplacement'])->name('return_inquiries.replacement');
        Route::post('/return-inquiries/{inquiry}/refund-review', [ReturnInquiryController::class, 'escalateRefund'])->name('return_inquiries.refund_review');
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
        Route::get('/reports/shipping/export', [ReportController::class, 'exportShipping'])->name('reports.shipping.export');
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
