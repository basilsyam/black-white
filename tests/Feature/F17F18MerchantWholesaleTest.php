<?php

namespace Tests\Feature;

use App\Models\AccountAudit;
use App\Models\MerchantApplication;
use App\Models\MerchantProfileChange;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Accounts;
use App\Services\CatalogService;
use App\Services\CustomerAccountService;
use App\Services\OrderService;
use App\Support\PricingAudience;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class F17F18MerchantWholesaleTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Strong-Merchant-Pass-2026!';

    public function test_merchant_application_lifecycle_single_pending_rejection_reapply_and_profile_change(): void
    {
        $owner = $this->createStaff('owner');
        $customer = $this->createCustomer('shop@example.test', '+970591000001');

        // Guest redirected to login with safe intended destination
        $this->get(route('merchant.apply'))
            ->assertRedirect(route('login', ['intended' => '/merchant/apply']));

        // Submit valid 7-field application (no document upload)
        $this->actingAs($customer)->postJson(route('merchant.apply.store'), $this->applicationPayload())
            ->assertCreated()
            ->assertJsonPath('status', 'pending');

        $customer->refresh();
        $this->assertSame('customer', $customer->account_type);
        $this->assertSame('pending', $customer->merchant_status);
        $this->assertSame('retail', app(PricingAudience::class)->resolve($customer));
        $this->assertNull($customer->email_verified_at);
        $this->assertNull($customer->phone_verified_at);

        // Duplicate pending submission rejected (409)
        $this->actingAs($customer)->postJson(route('merchant.apply.store'), $this->applicationPayload())
            ->assertConflict();

        $app1 = MerchantApplication::where('user_id', $customer->id)->sole();

        // Admin rejects without reason -> 422; with reason -> rejected
        $this->actingAs($owner)->postJson(route('admin.merchant-applications.decide', $app1), [
            'decision' => 'rejected',
            'reason' => '',
            'version' => $app1->version,
            'staff_password' => self::PASSWORD,
        ])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->actingAs($owner)->postJson(route('admin.merchant-applications.decide', $app1), [
            'decision' => 'rejected',
            'reason' => 'Incomplete business address',
            'version' => $app1->version,
            'staff_password' => self::PASSWORD,
        ])->assertOk();

        $this->assertSame('rejected', $customer->fresh()->merchant_status);
        $this->assertSame('retail', app(PricingAudience::class)->resolve($customer->fresh()));

        // Customer sees safe rejection reason and can reapply
        $this->actingAs($customer->fresh())->get(route('merchant.apply'))
            ->assertOk()
            ->assertSee('Incomplete business address');

        $this->actingAs($customer->fresh())->postJson(route('merchant.apply.store'), $this->applicationPayload([
            'business_address' => 'Al-Irsal Street, Building 14, Ramallah',
        ]))->assertCreated();

        $this->assertSame(2, MerchantApplication::where('user_id', $customer->id)->count());
        $app2 = MerchantApplication::where('user_id', $customer->id)->latest('id')->firstOrFail();

        // Stale version conflict rejected
        $this->actingAs($owner)->postJson(route('admin.merchant-applications.decide', $app2), [
            'decision' => 'approved',
            'version' => 99,
            'staff_password' => self::PASSWORD,
        ])->assertConflict();

        // Admin approves app2 -> SAME user account now resolves to wholesale
        $this->actingAs($owner)->postJson(route('admin.merchant-applications.decide', $app2), [
            'decision' => 'approved',
            'version' => $app2->version,
            'staff_password' => self::PASSWORD,
        ])->assertOk();

        $customer->refresh();
        $this->assertSame('approved', $customer->merchant_status);
        $this->assertSame('wholesale', app(PricingAudience::class)->resolve($customer));

        // Approved merchant submits business profile update -> existing approved data remains effective until admin approves
        $this->actingAs($customer)->postJson(route('merchant.profile_change.store'), $this->applicationPayload([
            'business_name' => 'Updated Luxury Perfumes',
        ]))->assertCreated();

        $this->assertSame('Noor Perfumes', $app2->fresh()->business_name);
        $change = MerchantProfileChange::where('user_id', $customer->id)->sole();

        $this->actingAs($owner)->postJson(route('admin.merchant-profile-changes.review', $change), [
            'decision' => 'approved',
            'staff_password' => self::PASSWORD,
        ])->assertOk();

        $this->assertSame('Updated Luxury Perfumes', $app2->fresh()->business_name);
    }

    public function test_admin_only_decisions_and_sales_view_contact_scope(): void
    {
        $owner = $this->createStaff('owner');
        $sales = $this->createStaff('employee', ['merchants.view', 'merchants.decide', 'merchants.set_activation']);
        $customer = $this->createCustomer('buyer@example.test', '+970591000002');

        $this->actingAs($customer)->postJson(route('merchant.apply.store'), $this->applicationPayload())->assertCreated();
        $app = MerchantApplication::where('user_id', $customer->id)->sole();

        // Sales can view/search queue and detail
        $this->actingAs($sales)->get(route('admin.merchant-applications.index', ['q' => 'Noor']))
            ->assertOk()
            ->assertSee('Noor Perfumes');
        $this->actingAs($sales)->get(route('admin.merchant-applications.show', $app))->assertOk();

        // Sales CANNOT approve, reject, suspend, or access wholesale settings (owner-only!)
        $this->actingAs($sales)->postJson(route('admin.merchant-applications.decide', $app), [
            'decision' => 'approved',
            'version' => $app->version,
            'staff_password' => self::PASSWORD,
        ])->assertForbidden();

        $this->actingAs($sales)->postJson(route('admin.merchants.decision', $customer), [
            'decision' => 'approved',
        ])->assertForbidden();

        $this->actingAs($sales)->get(route('admin.wholesale-settings.index'))->assertForbidden();
        $this->actingAs($sales)->patchJson(route('admin.wholesale-settings.update'), [
            'is_enabled' => true,
            'min_order_ils' => '500',
            'version' => 1,
            'staff_password' => self::PASSWORD,
        ])->assertForbidden();

        // Owner CAN access wholesale settings
        $this->actingAs($owner)->get(route('admin.wholesale-settings.index'))->assertOk();
    }

    public function test_wholesale_pricing_missing_price_guard_minimum_order_and_suspension_transition(): void
    {
        $owner = $this->createStaff('owner');
        $customer = $this->createCustomer('wholesale@example.test', '+970591000003');
        [$product, $pricedVariant, $unpricedVariant] = $this->createPerfumeWithWholesaleVariants();

        // Approve customer as merchant
        $this->actingAs($customer)->postJson(route('merchant.apply.store'), $this->applicationPayload())->assertCreated();
        $app = MerchantApplication::where('user_id', $customer->id)->sole();
        $this->actingAs($owner)->postJson(route('admin.merchant-applications.decide', $app), [
            'decision' => 'approved',
            'version' => $app->version,
            'staff_password' => self::PASSWORD,
        ])->assertOk();
        $customer->refresh();

        // Catalog presentation: retail guest sees retail price only; approved merchant sees wholesale price & unpriced variant disabled
        $catalog = app(CatalogService::class);
        $retailPresented = $catalog->presentProduct($product->fresh(['brand', 'activeVariants', 'images']), 'retail');
        $this->assertSame(25000, $retailPresented['variants'][0]['price_agorot']);
        $this->assertTrue($retailPresented['variants'][1]['purchasable']);

        $wsPresented = $catalog->presentProduct($product->fresh(['brand', 'activeVariants', 'images']), 'wholesale');
        $this->assertSame(18000, $wsPresented['variants'][0]['price_agorot']);
        $this->assertFalse($wsPresented['variants'][0]['wholesale_unavailable']);
        $this->assertTrue($wsPresented['variants'][0]['purchasable']);
        $this->assertTrue($wsPresented['variants'][1]['wholesale_unavailable']);
        $this->assertFalse($wsPresented['variants'][1]['purchasable']);
        $this->assertSame(0, $wsPresented['variants'][1]['price_agorot']);

        // Storefront product detail & product card render wholesale unavailable label (never 0.00) when unpriced variant is selected
        $unpricedOnlyProduct = Product::create([
            'internal_code' => 'F18-ONLY-UNPRICED',
            'product_type' => 'perfume',
            'perfume_gender' => 'unisex',
            'name_ar' => 'عطر بلا جملة',
            'name_en' => 'No Wholesale',
            'name_he' => 'ללא סיטונאות',
            'slug_ar' => 'no-ws-ar',
            'slug_en' => 'no-ws-en',
            'slug_he' => 'no-ws-he',
            'publication_status' => 'published',
            'published_at' => now(),
        ]);
        ProductVariant::create([
            'product_id' => $unpricedOnlyProduct->id,
            'sku' => 'WS-NONE-100',
            'label_ar' => '100 مل',
            'label_en' => '100 ml',
            'label_he' => '100 מ"ל',
            'retail_price_agorot' => 20000,
            'wholesale_price_agorot' => null,
            'stock_quantity' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($customer)->get(route('catalog.product', $unpricedOnlyProduct))
            ->assertOk()
            ->assertSee(__('f18.wholesale_unavailable'));

        // Numeric wholesale price filter excludes products without any wholesale-priced variant
        $filteredIds = $catalog->storefrontQuery(['min_price' => '1', 'max_price' => '500'], null, 'wholesale')
            ->pluck('id')
            ->all();
        $this->assertContains($product->id, $filteredIds);
        $this->assertNotContains($unpricedOnlyProduct->id, $filteredIds);

        // Unpriced variant cannot be checked out by wholesale merchant (no retail fallback!)
        $orders = app(OrderService::class);
        $badQuote = $orders->quote([['variant_id' => $unpricedVariant->id, 'quantity' => 1]], [], $customer, 'west_bank');
        $this->assertTrue($badQuote['has_unavailable_lines']);
        $this->assertSame('wholesale_unavailable', $badQuote['lines'][0]['availability_reason']);

        // Admin configures wholesale minimum order: 1000.00 ILS (100000 agorot)
        $this->actingAs($owner)->patchJson(route('admin.wholesale-settings.update'), [
            'is_enabled' => true,
            'min_order_ils' => '1000.00',
            'version' => 1,
            'staff_password' => self::PASSWORD,
        ])->assertOk()->assertJsonPath('min_order_agorot', 100000);
        $this->assertSame(1, AccountAudit::where('action', 'wholesale.settings_updated')->count());

        // Approved merchant can quote >2 perfume units (exempt from retail 2-unit cap), but 2 units (360 ILS) is below 1000 ILS min
        $belowQuote = $orders->quote([['variant_id' => $pricedVariant->id, 'quantity' => 2]], [], $customer, 'west_bank');
        $this->assertTrue($belowQuote['wholesale_minimum']['enabled']);
        $this->assertFalse($belowQuote['wholesale_minimum']['meets_minimum']);
        $this->assertSame(36000, $belowQuote['wholesale_minimum']['qualifying_subtotal_agorot']);
        $this->assertSame(64000, $belowQuote['wholesale_minimum']['remaining_agorot']);

        // Checkout below minimum is blocked with 422
        $this->actingAs($customer)->postJson(route('checkout.store'), $this->checkoutPayload($pricedVariant->id, 2, $belowQuote['fingerprint']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('wholesale_minimum');

        // 6 units = 1080.00 ILS >= 1000.00 ILS -> allowed & succeeds!
        $okQuote = $orders->quote([['variant_id' => $pricedVariant->id, 'quantity' => 6]], [], $customer, 'west_bank');
        $this->assertTrue($okQuote['wholesale_minimum']['meets_minimum']);
        $this->assertSame(0, $okQuote['wholesale_minimum']['remaining_agorot']);

        $this->actingAs($customer)->postJson(route('checkout.store'), $this->checkoutPayload($pricedVariant->id, 6, $okQuote['fingerprint']))
            ->assertCreated();

        // Order appears in unified F16 account orders & overview
        $this->actingAs($customer)->get(route('account.overview'))
            ->assertOk()
            ->assertSee(__('f18.approved_badge'));
        $this->actingAs($customer)->get(route('account.orders'))->assertOk();

        // Admin suspends ONLY merchant entitlement -> account stays active as retail, 2-unit cap re-applied!
        $this->actingAs($owner)->postJson(route('admin.merchants.suspend_entitlement', $customer), [
            'reason' => 'Pending review',
            'staff_password' => self::PASSWORD,
        ])->assertOk();

        $customer->refresh();
        $this->assertTrue($customer->active);
        $this->assertSame('suspended', $customer->merchant_status);
        $this->assertSame('retail', app(PricingAudience::class)->resolve($customer));

        // Suspended merchant can no longer quote 5 units of perfume (retail cap = 2)
        $this->actingAs($customer)->postJson(route('cart.quote'), [
            'lines' => [['variant_id' => $pricedVariant->id, 'quantity' => 5]],
            'delivery_region_id' => 'west_bank',
        ])->assertUnprocessable();

        // Admin reactivates merchant entitlement -> wholesale restored
        $this->actingAs($owner)->postJson(route('admin.merchants.reactivate_entitlement', $customer), [
            'reason' => 'Review completed',
            'staff_password' => self::PASSWORD,
        ])->assertOk();
        $this->assertSame('wholesale', app(PricingAudience::class)->resolve($customer->fresh()));
    }

    private function applicationPayload(array $overrides = []): array
    {
        return array_merge([
            'business_name' => 'Noor Perfumes',
            'responsible_name' => 'Ahmad Khalil',
            'country_calling_code' => '+970',
            'phone_region' => 'PS',
            'phone' => '0591234567',
            'email' => 'business@noor.test',
            'country' => 'Palestine',
            'city' => 'Ramallah',
            'business_address' => 'Main Street 10, Ramallah',
        ], $overrides);
    }

    private function checkoutPayload(int $variantId, int $qty, string $fingerprint): array
    {
        return [
            'cart' => json_encode([
                'lines' => [['variant_id' => $variantId, 'quantity' => $qty]],
                'codes' => [],
            ]),
            'delivery_region_id' => 'west_bank',
            'full_name' => 'Ahmad Khalil',
            'country_calling_code' => '+970',
            'phone_region' => 'PS',
            'phone' => '0591234567',
            'governorate' => 'Ramallah',
            'street' => 'Main St',
            'building_identifier' => '10',
            'payment_method' => 'cash_on_delivery',
            'quote_fingerprint' => $fingerprint,
            'idempotency_key' => 'ws-'.strtolower(str()->random(16)),
            'policy_acknowledged' => true,
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
        ];
    }

    private function createCustomer(string $email, string $phone): User
    {
        return app(CustomerAccountService::class)->register([
            'name' => 'Customer '.substr($email, 0, 5),
            'country_calling_code' => '+970',
            'phone_region' => 'PS',
            'phone' => $phone,
            'email' => $email,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'terms_accepted' => '1',
        ]);
    }

    private function createStaff(string $type, array $permissions = []): User
    {
        $user = app(Accounts::class)->create([
            'name' => 'Staff '.$type,
            'username' => $type.'-'.strtolower(str()->random(8)),
            'phone' => '+970591234567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ], $type === 'employee' ? 'merchant' : $type);

        if ($type === 'employee') {
            $user->forceFill([
                'account_type' => 'employee',
                'merchant_status' => null,
                'phone' => null,
                'permissions' => $permissions,
            ])->save();
        }

        return $user->fresh();
    }

    private function createPerfumeWithWholesaleVariants(): array
    {
        $suffix = strtolower(str()->random(6));
        $product = Product::create([
            'internal_code' => 'F18-'.$suffix,
            'product_type' => 'perfume',
            'perfume_gender' => 'unisex',
            'name_ar' => 'عود جملة',
            'name_en' => 'Wholesale Oud',
            'name_he' => 'אוד סיטונאי',
            'slug_ar' => 'ws-oud-ar-'.$suffix,
            'slug_en' => 'ws-oud-en-'.$suffix,
            'slug_he' => 'ws-oud-he-'.$suffix,
            'publication_status' => 'published',
            'published_at' => now(),
        ]);

        $priced = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'WS-100-'.strtoupper($suffix),
            'label_ar' => '100 مل',
            'label_en' => '100 ml',
            'label_he' => '100 מ"ל',
            'retail_price_agorot' => 25000,
            'wholesale_price_agorot' => 18000,
            'stock_quantity' => 20,
            'is_active' => true,
        ]);

        $unpriced = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'WS-50-'.strtoupper($suffix),
            'label_ar' => '50 مل',
            'label_en' => '50 ml',
            'label_he' => '50 מ"ל',
            'retail_price_agorot' => 15000,
            'wholesale_price_agorot' => null,
            'stock_quantity' => 20,
            'is_active' => true,
        ]);

        return [$product, $priced, $unpriced];
    }
}
