<?php

namespace Tests\Feature;

use App\Models\AccountAudit;
use App\Models\CustomerAddress;
use App\Models\CustomerPasswordRecoveryToken;
use App\Models\DeliveryRegion;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Accounts;
use App\Services\CustomerAccountService;
use App\Services\CustomerRecoveryService;
use App\Support\PricingAudience;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class F15F16CustomerAccountTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Strong-Customer-Pass-2026!';

    public function test_retail_registration_validates_fields_international_phones_consent_and_role_safety(): void
    {
        $this->get(route('register'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        // Reject missing consent & invalid phone
        $this->postJson(route('register.store'), [
            'name' => 'Ahmad Customer',
            'country_calling_code' => '+970',
            'phone_region' => 'PS',
            'phone' => 'invalid',
            'email' => 'ahmad@example.test',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertUnprocessable()->assertJsonValidationErrors(['phone', 'terms_accepted']);

        // Valid registration with UK international number (+44) and privilege-escalation attempt
        $this->postJson(route('register.store'), [
            'name' => '  Laila Hassan  ',
            'country_calling_code' => '+44',
            'phone_region' => 'GB',
            'phone' => '07911 123456',
            'email' => '  Laila@Example.Test ',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'terms_accepted' => '1',
            'account_type' => 'owner',
            'active' => false,
            'email_verified_at' => now()->toIso8601String(),
            'permissions' => ['backups.restore'],
        ])->assertCreated();

        $customer = User::where('email', 'laila@example.test')->sole();
        $this->assertSame('Laila Hassan', $customer->name);
        $this->assertSame('+447911123456', $customer->phone_canonical);
        $this->assertSame('customer', $customer->account_type);
        $this->assertTrue($customer->active);
        $this->assertNull($customer->email_verified_at);
        $this->assertNull($customer->phone_verified_at);
        $this->assertNull($customer->permissions);
        $this->assertNotNull($customer->terms_accepted_at);
        $this->assertSame(config('policy.versions.terms'), $customer->terms_version);
        $this->assertSame(config('policy.versions.privacy'), $customer->privacy_version);
        $this->assertSame('retail', app(PricingAudience::class)->resolve($customer));
        $this->assertAuthenticatedAs($customer);

        // Logout then test duplicate normalized email and duplicate canonical phone rejection
        $this->postJson(route('logout'))->assertNoContent();
        $this->postJson(route('register.store'), [
            'name' => 'Duplicate User',
            'country_calling_code' => '+44',
            'phone_region' => 'GB',
            'phone' => '+44 7911 123456',
            'email' => 'LAILA@example.test',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'terms_accepted' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'phone']);
    }

    public function test_login_by_email_and_phone_intended_safety_and_guest_cart_wishlist_merge(): void
    {
        $customer = $this->createCustomer('sara@example.test', '+970591234567');
        [$perfume, $variant] = $this->createPerfumeProduct(10);

        // Open-redirect and cross-guard /admin redirect must be ignored
        $this->post(route('login.store'), [
            'username' => '+970591234567',
            'password' => self::PASSWORD,
            'intended' => 'https://evil.example/steal',
        ])->assertRedirect(route('account.overview'));

        $this->post(route('logout'))->assertRedirect(route('home'));

        $this->post(route('login.store'), [
            'username' => 'SARA@example.test',
            'password' => self::PASSWORD,
            'intended' => '/admin/orders',
        ])->assertRedirect(route('account.overview'));

        // Safe internal storefront intended route is honored
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->post(route('login.store'), [
            'username' => 'sara@example.test',
            'password' => self::PASSWORD,
            'intended' => '/cart',
        ])->assertRedirect('/cart');

        // Merge guest cart (requesting 4 units of retail perfume -> capped at 2 with explicit warning) & wishlist
        $response = $this->postJson(route('account.sync_guest_state'), [
            'cart_lines' => [
                ['variant_id' => $variant->id, 'quantity' => 4],
            ],
            'wishlist_ids' => [$perfume->id, $perfume->id, 999999],
        ])->assertOk();

        $response->assertJsonPath('cart_lines.0.variant_id', $variant->id);
        $response->assertJsonPath('cart_lines.0.quantity', 2);
        $response->assertJsonPath('warnings.0.code', 'perfume_cap_exceeded');
        $response->assertJsonPath('wishlist_ids', [$perfume->id]);

        // Suspended account gets same generic invalid credentials error
        $this->post(route('logout'));
        $customer->forceFill(['active' => false])->save();
        $this->postJson(route('login.store'), [
            'username' => 'sara@example.test',
            'password' => self::PASSWORD,
        ])->assertUnprocessable()->assertJsonValidationErrors('username');
    }

    public function test_orders_ownership_isolation_reorder_addresses_and_password_change(): void
    {
        $region = DeliveryRegion::where('identifier', 'west_bank')->firstOrFail();
        [$perfume, $variant] = $this->createPerfumeProduct(5);

        $customerA = $this->createCustomer('a@example.test', '+970591111111');
        $customerB = $this->createCustomer('b@example.test', '+970592222222');

        // Guest order with Customer A's phone must NEVER appear in Customer A's account history
        $guestOrder = $this->createOrder(null, $customerA->phone_canonical, $region, $perfume, $variant, 'new');
        // Owned orders for Customer A
        $ownedActive = $this->createOrder($customerA->id, $customerA->phone_canonical, $region, $perfume, $variant, 'confirmed');
        $ownedDone = $this->createOrder($customerA->id, $customerA->phone_canonical, $region, $perfume, $variant, 'delivered');

        $this->actingAs($customerA);
        $this->get(route('account.orders'))
            ->assertOk()
            ->assertSee($ownedActive->public_reference)
            ->assertSee($ownedDone->public_reference)
            ->assertDontSee($guestOrder->public_reference);

        $this->get(route('account.orders', ['filter' => 'completed']))
            ->assertOk()
            ->assertSee($ownedDone->public_reference)
            ->assertDontSee($ownedActive->public_reference);

        // Owned order opens F13 tracking details; another user gets 404/403 even with signed URL
        $this->get(route('account.orders.show', $ownedActive))->assertOk()->assertSee($ownedActive->public_reference);
        $signedSuccess = URL::temporarySignedRoute('orders.success', now()->addMinutes(10), ['order' => $ownedActive->id]);

        $this->actingAs($customerB)->get(route('account.orders.show', $ownedActive))->assertNotFound();
        $this->actingAs($customerB)->get($signedSuccess)->assertForbidden();
        $this->actingAs($customerB)->postJson(route('account.orders.reorder', $ownedActive))->assertNotFound();

        // Reorder adds live sellable variant respecting cap without creating a new order
        $ordersBefore = Order::count();
        $this->actingAs($customerA)->postJson(route('account.orders.reorder', $ownedActive), [
            'cart_lines' => [['variant_id' => $variant->id, 'quantity' => 2]],
        ])->assertOk()
            ->assertJsonPath('cart_lines.0.quantity', 2)
            ->assertJsonPath('warnings.0.code', 'perfume_cap_exceeded');
        $this->assertSame($ordersBefore, Order::count());

        // Address CRUD & single default & cross-user denial
        $this->actingAs($customerA)->postJson(route('account.addresses.store'), [
            'label' => 'Home',
            'recipient_name' => 'Customer A',
            'country_calling_code' => '+970',
            'phone_region' => 'PS',
            'phone' => '0591111111',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'Ramallah',
            'street' => 'Main St',
            'building_identifier' => '12',
            'is_default' => true,
        ])->assertCreated();

        $addr1 = CustomerAddress::where('user_id', $customerA->id)->sole();
        $this->assertTrue($addr1->is_default);

        $this->postJson(route('account.addresses.store'), [
            'label' => 'Work',
            'recipient_name' => 'Customer A',
            'country_calling_code' => '+970',
            'phone_region' => 'PS',
            'phone' => '0591111111',
            'delivery_region_id' => 'west_bank',
            'governorate' => 'Nablus',
            'street' => 'Office Rd',
            'building_identifier' => '5',
            'is_default' => true,
        ])->assertCreated();

        $this->assertFalse($addr1->fresh()->is_default);
        $this->assertSame(1, CustomerAddress::where('user_id', $customerA->id)->where('is_default', true)->count());

        // Customer B cannot modify or delete Customer A's address
        $this->actingAs($customerB)->deleteJson(route('account.addresses.destroy', $addr1))->assertForbidden();

        // Authenticated password change rejects wrong current password, updates hash & increments session_version
        $this->actingAs($customerA)->patchJson(route('account.password.update'), [
            'current_password' => 'wrong-password-123',
            'password' => 'New-Strong-Password-2026!',
            'password_confirmation' => 'New-Strong-Password-2026!',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $oldVersion = $customerA->session_version;
        $this->actingAs($customerA)->patchJson(route('account.password.update'), [
            'current_password' => self::PASSWORD,
            'password' => 'New-Strong-Password-2026!',
            'password_confirmation' => 'New-Strong-Password-2026!',
        ])->assertOk();

        $this->assertSame($oldVersion + 1, $customerA->fresh()->session_version);
        $this->assertTrue(Hash::check('New-Strong-Password-2026!', $customerA->fresh()->password));
    }

    public function test_sales_assisted_recovery_security_single_use_expiry_and_non_consumption_on_get(): void
    {
        $owner = $this->createStaff('owner');
        $salesViewOnly = $this->createStaff('employee', ['customers.view']);
        $salesRecovery = $this->createStaff('employee', ['customers.view', 'customers.issue_recovery']);
        $customer = $this->createCustomer('recover@example.test', '+970593333333');

        // Unauthorized staff cannot issue recovery link
        $this->actingAs($salesViewOnly)->postJson(route('admin.customers.recovery', $customer), [
            'verification_method' => 'established_whatsapp',
            'verification_outcome' => 'verified',
            'reason' => 'Customer forgot password',
            'staff_password' => self::PASSWORD,
        ])->assertForbidden();

        // Wrong staff reauth password rejected
        $this->actingAs($salesRecovery)->postJson(route('admin.customers.recovery', $customer), [
            'verification_method' => 'established_whatsapp',
            'verification_outcome' => 'verified',
            'reason' => 'Customer forgot password',
            'staff_password' => 'wrong-staff-pw',
        ])->assertUnprocessable()->assertJsonValidationErrors('staff_password');

        // Unverified ownership blocks issuance and logs audit
        $this->actingAs($salesRecovery)->postJson(route('admin.customers.recovery', $customer), [
            'verification_method' => 'established_whatsapp',
            'verification_outcome' => 'unverified',
            'reason' => 'Caller could not confirm',
            'staff_password' => self::PASSWORD,
        ])->assertUnprocessable()->assertJsonValidationErrors('verification_outcome');
        $this->assertSame(1, AccountAudit::where('target_id', $customer->id)->where('action', 'customer.recovery_denied')->count());

        // Cannot target staff/owner via customer recovery endpoint
        $this->actingAs($owner)->postJson(route('admin.customers.recovery', $salesViewOnly), [
            'verification_method' => 'admin_manual_review',
            'verification_outcome' => 'verified',
            'reason' => 'Test',
            'staff_password' => self::PASSWORD,
        ])->assertForbidden();

        // Issue link #1 then link #2 -> link #1 must be revoked
        $res1 = $this->actingAs($salesRecovery)->postJson(route('admin.customers.recovery', $customer), [
            'verification_method' => 'established_whatsapp',
            'verification_outcome' => 'verified',
            'reason' => 'Verified via existing thread',
            'staff_password' => self::PASSWORD,
        ])->assertCreated();
        $url1 = $res1->json('url');

        $res2 = $this->actingAs($salesRecovery)->postJson(route('admin.customers.recovery', $customer), [
            'verification_method' => 'established_phone_call',
            'verification_outcome' => 'verified',
            'reason' => 'Re-issued',
            'staff_password' => self::PASSWORD,
        ])->assertCreated();
        $url2 = $res2->json('url');

        // No raw token in DB or audit logs
        $token2 = basename(parse_url($url2, PHP_URL_PATH));
        $this->assertStringNotContainsString($token2, CustomerPasswordRecoveryToken::all()->toJson());
        $this->assertStringNotContainsString($token2, AccountAudit::all()->toJson());
        $this->assertNotNull(CustomerPasswordRecoveryToken::orderBy('id')->first()->revoked_at);

        // Logout staff to act as unauthenticated customer
        $this->post(route('logout'));

        // GET link #2 multiple times (e.g. link preview) does NOT consume it
        $this->get($url2)
            ->assertRedirect(route('password.reset.form'))
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get($url2)->assertRedirect(route('password.reset.form'));
        $this->get(route('password.reset.form'))->assertOk()->assertSee(__('f15.recovery.submit'));

        // Consume via POST -> updates password, increments session_version, does NOT auto-login
        $oldSessionVersion = $customer->fresh()->session_version;
        $this->post(route('password.reset.store'), [
            'password' => 'Reset-New-Password-2026!',
            'password_confirmation' => 'Reset-New-Password-2026!',
        ])->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertSame($oldSessionVersion + 1, $customer->fresh()->session_version);
        $this->assertTrue(Hash::check('Reset-New-Password-2026!', $customer->fresh()->password));
        $this->assertFalse(Hash::check(self::PASSWORD, $customer->fresh()->password));

        // Replaying used token fails cleanly
        $this->get($url2)->assertRedirect(route('password.reset.form'));
        $this->get(route('password.reset.form'))->assertOk()->assertSee(__('f15.recovery.invalid_title'));

        // Expired token (>15 min) is rejected
        $issued = app(CustomerRecoveryService::class)->issue($owner, $customer, [
            'verification_method' => 'admin_manual_review',
            'verification_outcome' => 'verified',
            'reason' => 'Expiry test',
            'staff_password' => self::PASSWORD,
        ]);
        $this->travel(16)->minutes();
        $this->get($issued['url'])->assertRedirect(route('password.reset.form'));
        $this->get(route('password.reset.form'))->assertOk()->assertSee(__('f15.recovery.invalid_title'));
    }

    public function test_staff_customer_management_permissions_search_suspension_and_isolation(): void
    {
        $owner = $this->createStaff('owner');
        $salesView = $this->createStaff('employee', ['customers.view']);
        $merchant = $this->createStaff('merchant');
        $customer = $this->createCustomer('client@example.test', '+970594444444');

        // List excludes merchants/employees/owners and supports search
        $this->actingAs($salesView)->get(route('admin.customers.index', ['q' => 'client@example.test']))
            ->assertOk()
            ->assertSee($customer->name)
            ->assertDontSee($merchant->name);

        // View-only staff cannot edit, suspend, or access merchant via customer route
        $this->actingAs($salesView)->patchJson(route('admin.customers.update', $customer), ['name' => 'Nope'])->assertForbidden();
        $this->actingAs($salesView)->patchJson(route('admin.customers.activation', $customer), [
            'active' => false,
            'reason' => 'Test',
            'staff_password' => self::PASSWORD,
        ])->assertForbidden();
        $this->actingAs($owner)->get(route('admin.customers.show', $merchant))->assertForbidden();

        // Owner suspends customer with reauth & reason -> revokes session_version
        $beforeVer = $customer->session_version;
        $this->actingAs($owner)->patchJson(route('admin.customers.activation', $customer), [
            'active' => false,
            'reason' => 'Policy abuse',
            'staff_password' => self::PASSWORD,
        ])->assertOk();

        $customer->refresh();
        $this->assertFalse($customer->active);
        $this->assertSame('Policy abuse', $customer->suspended_reason);
        $this->assertSame($beforeVer + 1, $customer->session_version);

        // Reactivate
        $this->actingAs($owner)->patchJson(route('admin.customers.activation', $customer), [
            'active' => true,
            'reason' => 'Resolved',
            'staff_password' => self::PASSWORD,
        ])->assertOk();
        $this->assertTrue($customer->fresh()->active);
    }

    private function createCustomer(string $email, string $phone): User
    {
        return app(CustomerAccountService::class)->register([
            'name' => 'Customer '.substr($email, 0, 4),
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

    private function createPerfumeProduct(int $stock): array
    {
        $suffix = strtolower(str()->random(6));
        $product = Product::create([
            'internal_code' => 'F15-'.$suffix,
            'product_type' => 'perfume',
            'perfume_gender' => 'unisex',
            'name_ar' => 'عطر اختبار',
            'name_en' => 'Test Perfume',
            'name_he' => 'בושם בדיקה',
            'slug_ar' => 'test-perfume-ar-'.$suffix,
            'slug_en' => 'test-perfume-en-'.$suffix,
            'slug_he' => 'test-perfume-he-'.$suffix,
            'publication_status' => 'published',
            'published_at' => now(),
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'SKU-'.strtoupper(str()->random(8)),
            'label_ar' => '100 مل',
            'label_en' => '100 ml',
            'label_he' => '100 מ"ל',
            'retail_price_agorot' => 25000,
            'wholesale_price_agorot' => 18000,
            'stock_quantity' => $stock,
            'is_active' => true,
        ]);

        return [$product, $variant];
    }

    private function createOrder(?int $customerUserId, string $phone, DeliveryRegion $region, Product $product, ProductVariant $variant, string $status): Order
    {
        $order = Order::create([
            'order_number' => 'ORD-'.strtoupper(str()->random(10)),
            'customer_user_id' => $customerUserId,
            'customer_audience' => 'retail',
            'customer_name' => 'Test Buyer',
            'phone_normalized' => $phone,
            'phone_display' => $phone,
            'payment_method' => 'cash_on_delivery',
            'delivery_region_id' => $region->id,
            'delivery_region_snapshot' => [
                'identifier' => $region->identifier,
                'name_ar' => $region->name_ar,
                'name_en' => $region->name_en,
                'name_he' => $region->name_he,
                'fee_agorot' => $region->delivery_fee_agorot,
            ],
            'governorate' => 'Ramallah',
            'street' => 'Main St',
            'building_identifier' => '1',
            'language' => 'ar',
            'source' => 'website',
            'status' => $status,
            'version' => 1,
            'financial_version' => 1,
            'payment_status' => 'unpaid',
            'original_merchandise_agorot' => 25000,
            'offer_discount_agorot' => 0,
            'merchandise_coupon_discount_agorot' => 0,
            'delivery_fee_agorot' => 2000,
            'delivery_coupon_discount_agorot' => 0,
            'final_total_agorot' => 27000,
            'paid_amount_agorot' => 0,
            'refunded_amount_agorot' => 0,
            'overpayment_detected' => false,
            'currency' => 'ILS',
            'accepted_quote_fingerprint' => hash('sha256', 'test'),
            'submitted_at' => now(),
            'policy_accepted_at' => now(),
            'terms_version' => config('policy.versions.terms'),
            'returns_version' => config('policy.versions.returns'),
            'privacy_version' => config('policy.versions.privacy'),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'sku' => $variant->sku,
            'product_type' => $product->product_type,
            'product_name' => $product->name_ar,
            'variant_name' => $variant->label_ar,
            'quantity' => 1,
            'confirmed_quantity' => 0,
            'original_unit_price_agorot' => 25000,
            'promotional_unit_price_agorot' => 25000,
            'final_unit_price_agorot' => 25000,
            'line_subtotal_agorot' => 25000,
            'coupon_discount_agorot' => 0,
            'final_line_total_agorot' => 25000,
            'currency' => 'ILS',
        ]);

        return $order;
    }
}
