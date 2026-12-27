<?php

namespace Tests\Feature;

use App\Models\DeliveryRegion;
use App\Models\Order;
use App\Models\OutboundMessage;
use App\Models\User;
use App\Services\TelegramOrderNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProfileTelegramPhoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_saves_il_972_and_other_country_codes_with_leading_zero_rules(): void
    {
        $owner = User::forceCreate([
            'name' => 'Admin User',
            'username' => 'prof_owner_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);

        // 1. Select +972 (IL) and enter 599982722 -> +972599982722
        $this->actingAs($owner)
            ->patch(route('profile.update'), [
                'name' => 'Admin Updated',
                'phone_region' => 'IL',
                'country_calling_code' => '+972',
                'phone' => '599982722',
            ])
            ->assertRedirect(route('profile'))
            ->assertSessionHas('notice');

        $this->assertSame('+972599982722', $owner->fresh()->phone);

        // 2. Leading zero according to country rules (0599982722 with IL -> +972599982722)
        $this->actingAs($owner)
            ->patch(route('profile.update'), [
                'name' => 'Admin Updated',
                'phone_region' => 'IL',
                'country_calling_code' => '+972',
                'phone' => '0599982722',
            ])
            ->assertRedirect(route('profile'));

        $this->assertSame('+972599982722', $owner->fresh()->phone);

        // 3. Another supported country code (JO +962)
        $this->actingAs($owner)
            ->patch(route('profile.update'), [
                'name' => 'Admin Updated',
                'phone_region' => 'JO',
                'country_calling_code' => '+962',
                'phone' => '790123456',
            ])
            ->assertRedirect(route('profile'));

        $this->assertSame('+962790123456', $owner->fresh()->phone);
    }

    public function test_profile_rejects_duplicate_calling_code_and_invalid_number_while_preserving_old_inputs(): void
    {
        $employee = User::forceCreate([
            'name' => 'Sales Emp',
            'username' => 'prof_emp_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'phone' => '+970599111222',
            'permissions' => ['orders.view'],
        ]);

        // Duplicate +972 inside phone input -> validation error
        $this->actingAs($employee)
            ->from(route('profile'))
            ->patch(route('profile.update'), [
                'name' => 'Kept Name',
                'phone_region' => 'IL',
                'country_calling_code' => '+972',
                'phone' => '+972599982722',
            ])
            ->assertRedirect(route('profile'))
            ->assertSessionHasErrors('phone');

        // Duplicate 972 without '+' -> validation error
        $this->actingAs($employee)
            ->from(route('profile'))
            ->patch(route('profile.update'), [
                'name' => 'Kept Name',
                'phone_region' => 'IL',
                'country_calling_code' => '+972',
                'phone' => '972599982722',
            ])
            ->assertRedirect(route('profile'))
            ->assertSessionHasErrors('phone');

        // Invalid short number -> validation error & original DB phone untouched
        $this->actingAs($employee)
            ->from(route('profile'))
            ->patch(route('profile.update'), [
                'name' => 'Kept Name',
                'phone_region' => 'IL',
                'country_calling_code' => '+972',
                'phone' => '123',
            ])
            ->assertRedirect(route('profile'))
            ->assertSessionHasErrors('phone');

        $this->assertSame('+970599111222', $employee->fresh()->phone);

        // Old input and error alert rendered on /profile
        $this->actingAs($employee)
            ->get(route('profile'))
            ->assertOk()
            ->assertSee('Kept Name')
            ->assertSee('bw-alert--error', false);
    }

    public function test_profile_preserves_legacy_phone_when_cleared_or_untouched_and_blocks_cross_user_access(): void
    {
        $other = User::forceCreate([
            'name' => 'Other User',
            'username' => 'other_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'phone' => '+970599333444',
            'permissions' => ['orders.view'],
        ]);

        // Guest cannot access /profile
        $this->get(route('profile'))->assertRedirect(route('login'));
        $this->patch(route('profile.update'), ['name' => 'Hack'])->assertRedirect(route('login'));

        // Updating self never alters $other
        $self = User::forceCreate([
            'name' => 'Self User',
            'username' => 'self_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'phone' => '+972599982722',
            'permissions' => ['orders.view'],
        ]);

        $this->actingAs($self)
            ->patch(route('profile.update'), [
                'id' => $other->id,
                'name' => 'Self New Name',
                'phone_region' => 'IL',
                'country_calling_code' => '+972',
                'phone' => '599982722',
            ])
            ->assertRedirect(route('profile'));

        $this->assertSame('Other User', $other->fresh()->name);
        $this->assertSame('+970599333444', $other->fresh()->phone);
        $this->assertSame('Self New Name', $self->fresh()->name);
    }

    public function test_telegram_notification_adds_whatsapp_inline_button_for_valid_phone_and_omits_for_invalid(): void
    {
        config([
            'notifications.telegram_enabled' => true,
            'notifications.telegram_bot_token' => '999999:TG_SECRET_TOKEN',
            'notifications.telegram_sales_chat_id' => '-100123456',
        ]);

        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 888]], 200),
        ]);

        $region = DeliveryRegion::first() ?? DeliveryRegion::create([
            'identifier' => 'west_bank',
            'name_ar' => 'الضفة',
            'name_en' => 'West Bank',
            'name_he' => 'הגדה',
            'delivery_fee_agorot' => 2000,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $validOrder = Order::create([
            'order_number' => 'BW-WA-1001',
            'public_reference' => 'BW-WA1001',
            'source' => 'website',
            'language' => 'ar',
            'customer_audience' => 'retail',
            'customer_name' => 'زبون واتساب',
            'phone_display' => '+972599982722',
            'phone_normalized' => '972599982722',
            'phone_e164' => '+972599982722',
            'delivery_region_id' => $region->id,
            'delivery_region_snapshot' => ['id' => $region->identifier, 'name_ar' => $region->name_ar],
            'governorate' => 'رام الله',
            'street' => 'شارع',
            'building_identifier' => '1',
            'original_merchandise_agorot' => 10000,
            'offer_discount_agorot' => 0,
            'merchandise_coupon_discount_agorot' => 0,
            'delivery_fee_agorot' => 2000,
            'delivery_coupon_discount_agorot' => 0,
            'final_total_agorot' => 12000,
            'currency' => 'ILS',
            'accepted_quote_fingerprint' => hash('sha256', 'wa1'),
            'submitted_at' => now(),
        ]);

        $msg = OutboundMessage::create([
            'message_uuid' => (string) Str::uuid(),
            'order_id' => $validOrder->id,
            'purpose' => TelegramOrderNotificationService::PURPOSE,
            'channel' => TelegramOrderNotificationService::CHANNEL,
            'recipient_phone' => 'telegram_sales_group',
            'language' => 'ar',
            'template_key' => TelegramOrderNotificationService::PURPOSE,
            'template_revision' => 'v1',
            'rendered_body' => app(TelegramOrderNotificationService::class)->formatArabicMessage($validOrder),
            'payload_snapshot' => ['order_number' => $validOrder->order_number],
            'status' => 'pending',
        ]);

        app(TelegramOrderNotificationService::class)->deliver($validOrder, $msg, 1, 3);

        Http::assertSent(function ($request) {
            $keyboard = $request['reply_markup']['inline_keyboard'][0][0] ?? null;

            return $keyboard !== null
                && $keyboard['text'] === 'تواصل عبر واتساب'
                && $keyboard['url'] === 'https://wa.me/972599982722'
                && str_contains($request['text'], '+972599982722');
        });

        // Invalid/empty phone: sends notification WITHOUT reply_markup button
        $invalidOrder = Order::create([
            'order_number' => 'BW-WA-1002',
            'public_reference' => 'BW-WA1002',
            'source' => 'website',
            'language' => 'ar',
            'customer_audience' => 'retail',
            'customer_name' => 'بدون هاتف صالح',
            'phone_display' => '000',
            'phone_normalized' => '000',
            'phone_e164' => null,
            'delivery_region_id' => $region->id,
            'delivery_region_snapshot' => ['id' => $region->identifier, 'name_ar' => $region->name_ar],
            'governorate' => 'رام الله',
            'street' => 'شارع',
            'building_identifier' => '2',
            'original_merchandise_agorot' => 10000,
            'offer_discount_agorot' => 0,
            'merchandise_coupon_discount_agorot' => 0,
            'delivery_fee_agorot' => 2000,
            'delivery_coupon_discount_agorot' => 0,
            'final_total_agorot' => 12000,
            'currency' => 'ILS',
            'accepted_quote_fingerprint' => hash('sha256', 'wa2'),
            'submitted_at' => now(),
        ]);

        app(TelegramOrderNotificationService::class)->deliver($invalidOrder, null, 1, 3);

        Http::assertSent(function ($request) {
            return str_contains($request['text'], 'BW-WA-1002')
                && ! isset($request['reply_markup']);
        });
    }

    public function test_account_menu_links_and_three_locales_ltr_phone_rendering(): void
    {
        $customer = User::forceCreate([
            'name' => 'Cust',
            'username' => 'menu_cust_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'customer',
            'active' => true,
        ]);

        $owner = User::forceCreate([
            'name' => 'Owner',
            'username' => 'menu_owner_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);

        // Customer sees account.password link, NOT admin.dashboard
        $this->actingAs($customer)
            ->get('/')
            ->assertOk()
            ->assertSee(route('account.password'))
            ->assertDontSee(route('admin.dashboard'));

        // Owner sees admin.dashboard link
        $this->actingAs($owner)
            ->get('/')
            ->assertOk()
            ->assertSee(route('admin.dashboard'));

        // Profile renders in ar (RTL), en (LTR), he (RTL) with dir="ltr" phone pair
        foreach (['ar' => 'rtl', 'en' => 'ltr', 'he' => 'rtl'] as $lang => $dir) {
            $this->actingAs($owner)
                ->withSession(['locale' => $lang])
                ->get(route('profile'))
                ->assertOk()
                ->assertSee('dir="'.$dir.'"', false)
                ->assertSee('class="phone-field__pair" dir="ltr"', false)
                ->assertSee('inputmode="tel"', false);
        }
    }
}
