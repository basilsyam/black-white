<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class F11F14FlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_international_phone_order_is_unpaid_and_tracking_requires_matching_phone(): void
    {
        $product = Product::create(['internal_code' => 'INT-P', 'product_type' => 'perfume', 'name_ar' => 'عطر دولي', 'name_en' => 'International perfume', 'name_he' => 'בושם בינלאומי', 'slug_ar' => 'int-ar', 'slug_en' => 'int-en', 'slug_he' => 'int-he', 'publication_status' => 'published', 'published_at' => now()]);
        $variant = $product->variants()->create(['sku' => 'INT-V', 'label_ar' => '50 مل', 'label_en' => '50 ml', 'label_he' => '50 מ״ל', 'retail_price_agorot' => 10000, 'wholesale_price_agorot' => 8000, 'stock_quantity' => 5, 'is_active' => true]);
        $orders = app(OrderService::class);
        $lines = [['variant_id' => $variant->id, 'quantity' => 1]];
        $quote = $orders->quote($lines, [], null, 'west_bank', '+442071234567');
        $order = $orders->create([
            'lines' => $lines, 'codes' => [], 'delivery_region_id' => 'west_bank', 'full_name' => 'International customer',
            'country_calling_code' => '+44', 'phone_region' => 'GB', 'phone' => '020 7123 4567',
            'payment_method' => 'bank_transfer_on_delivery', 'governorate' => 'Ramallah', 'street' => 'Main Street',
            'building_identifier' => '5', 'quote_fingerprint' => $quote['fingerprint'], 'idempotency_key' => 'int-test-1',
            'policy_acknowledged' => true, 'terms_version' => config('policy.versions.terms'), 'returns_version' => config('policy.versions.returns'), 'privacy_version' => config('policy.versions.privacy'),
        ], null, hash('sha256', 'int-test-session'), 'en');

        $this->assertSame('+442071234567', $order->phone_normalized);
        $this->assertSame('unpaid', $order->payment_status);
        $this->assertSame('bank_transfer_on_delivery', $order->payment_method);
        $this->assertNotSame($order->order_number, $order->public_reference);

        $this->get(route('orders.track'))->assertOk()->assertDontSee($order->public_reference);
        $this->get(route('orders.track.poll'))->assertForbidden();
        $this->get(route('orders.track.print'))->assertForbidden();
        $this->post(route('orders.track.lookup'), ['reference' => $order->public_reference, 'country_calling_code' => '+44', 'phone_region' => 'GB', 'phone' => '020 7123 4568'])->assertSessionHasErrors('reference');
        $this->post(route('orders.track.lookup'), ['reference' => $order->public_reference, 'country_calling_code' => '+44', 'phone_region' => 'GB', 'phone' => '020 7123 4567'])->assertRedirect(route('orders.track'));
        $this->get(route('orders.track'))->assertOk()->assertSee($order->public_reference)->assertDontSee($order->phone_normalized);
        $this->get(route('orders.track.poll'))->assertOk()->assertJsonPath('payment_status', __('tracking.payments.unpaid'));
        $this->get(route('orders.track.print'))->assertOk()->assertSee($order->public_reference)->assertDontSee($order->phone_normalized);
        $this->withSession(['tracking_order_id' => $order->id, 'tracking_expires_at' => now()->subSecond()->timestamp])
            ->get(route('orders.track.poll'))->assertForbidden();
        $this->get(route('catalog.product', $product))->assertOk()->assertSee('International perfume');
        $this->getJson(route('catalog.product.related', ['product' => $product, 'offset' => 12]))->assertOk()->assertJsonPath('has_more', false);
    }

    public function test_public_info_pages_are_localized_and_social_links_reject_foreign_hosts(): void
    {
        foreach (['ar', 'en', 'he'] as $locale) {
            $this->get(route('info.about', ['lang' => $locale]))->assertOk()->assertSee(__('info.about.title'));
            $this->get(route('info.contact', ['lang' => $locale]))->assertOk();
        }
        $owner = User::forceCreate(['name' => 'Owner', 'username' => 'owner_links', 'password' => bcrypt('SecretPass123!'), 'account_type' => 'owner', 'active' => true]);
        $this->actingAs($owner)->patch(route('admin.storefront-links.update'), ['whatsapp' => '+972597850193', 'instagram' => 'https://evil.example/instagram', 'facebook' => ''])->assertSessionHasErrors('instagram');
        $this->actingAs($owner)->patch(route('admin.storefront-links.update'), ['whatsapp' => '+972597850193', 'instagram' => 'https://www.instagram.com/blackandwhite_ps/', 'facebook' => ''])->assertRedirect();
        $this->get(route('info.contact'))->assertOk()->assertSee('wa.me/972597850193');
    }

    public function test_phone_selector_is_shared_across_existing_entry_points(): void
    {
        $this->withSession(['locale' => 'ar'])->get('/checkout')->assertOk()->assertSee('name="phone_region"', false)->assertSee('value="PS"', false)->assertSee('value="IL"', false);
        $this->withSession(['locale' => 'he'])->get('/merchant/register')->assertOk()->assertSee('dir="rtl"', false)->assertSee('name="phone_region"', false);
        $this->withSession(['locale' => 'en'])->get('/orders/track')->assertOk()->assertSee('dir="ltr"', false)->assertSee('name="phone_region"', false);
    }
}
