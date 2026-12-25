<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\BackupRecord;
use App\Models\DeliveryRegion;
use App\Models\User;
use App\Services\BackupService;
use App\Services\CatalogService;
use App\Services\CustomerRecoveryService;
use App\Services\InventoryService;
use App\Services\OrderManagementService;
use App\Services\RestoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SecurityAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'Security Owner',
            'username' => 'sec_owner_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeEmployee(array $permissions = []): User
    {
        return User::forceCreate([
            'name' => 'Security Staff',
            'username' => 'sec_staff_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'permissions' => $permissions,
            'active' => true,
        ]);
    }

    public function test_login_intended_redirect_blocks_backslash_and_external_open_redirects(): void
    {
        $customerOne = User::forceCreate([
            'name' => 'Safe Customer One',
            'email' => 'safe1@example.test',
            'phone' => '+970599112233',
            'phone_canonical' => '+970599112233',
            'password' => bcrypt('CustomerSecret123!'),
            'account_type' => 'customer',
            'active' => true,
        ]);
        $customerTwo = User::forceCreate([
            'name' => 'Safe Customer Two',
            'email' => 'safe2@example.test',
            'phone' => '+970599112244',
            'phone_canonical' => '+970599112244',
            'password' => bcrypt('CustomerSecret123!'),
            'account_type' => 'customer',
            'active' => true,
        ]);

        foreach (['/\evil.com', '\\\\evil.com', '///evil.com', 'https://evil.com/phish', "/catalog\r\nSet-Cookie:a=1"] as $index => $badTarget) {
            $actor = $index < 3 ? $customerOne : $customerTwo;
            $response = $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.'.($index + 1)])
                ->post(route('login.store'), [
                    'username' => $actor->email,
                    'password' => 'CustomerSecret123!',
                    'intended' => $badTarget,
                ]);

            $response->assertRedirect(route('account.overview'));
            $this->post(route('logout'));
        }

        // Retail customer cannot be redirected into /admin even via intended param.
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.10'])
            ->post(route('login.store'), [
                'username' => $customerTwo->email,
                'password' => 'CustomerSecret123!',
                'intended' => '/admin/dashboard',
            ])->assertRedirect(route('account.overview'));
    }

    public function test_security_headers_applied_and_recovery_preserves_no_referrer(): void
    {
        $home = $this->get(route('home'));
        $home->assertOk();
        $home->assertHeader('X-Content-Type-Options', 'nosniff');
        $home->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $home->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $home->assertHeader('Cache-Control', 'no-store, private');

        $forgot = $this->get(route('password.forgot'));
        $forgot->assertOk();
        $forgot->assertHeader('X-Content-Type-Options', 'nosniff');
        $forgot->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $forgot->assertHeader('Referrer-Policy', 'no-referrer');
        $forgot->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_order_show_hides_paid_amount_and_financial_review_reason_without_payments_view(): void
    {
        $owner = $this->makeOwner();
        $catalog = app(CatalogService::class);
        $product = $catalog->createProduct([
            'internal_code' => 'SEC-ORD-1',
            'product_type' => 'perfume',
            'name_ar' => 'عطر أمان',
            'name_en' => 'Security Scent',
            'name_he' => 'בושם',
            'slug_ar' => 'sec-ar-1',
            'slug_en' => 'sec-en-1',
            'slug_he' => 'sec-he-1',
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'variants' => [[
                'sku' => 'SEC-SKU-1',
                'label_ar' => '100 مل',
                'label_en' => '100 ml',
                'label_he' => '100 מ"ל',
                'retail_price' => '250.00',
                'wholesale_price' => '170.00',
                'is_active' => true,
            ]],
        ]);
        $variant = $product->variants->first();
        app(InventoryService::class)->adjust($owner, $variant, 'addition', 10, 'Stock');

        $this->actingAs($owner);
        $order = app(OrderManagementService::class)->createManualOrder($owner, [
            'country_calling_code' => '+970',
            'phone' => '599445566',
            'delivery_region_id' => DeliveryRegion::where('is_active', true)->value('identifier') ?? 'west_bank',
            'full_name' => 'Privacy Buyer',
            'governorate' => 'Ramallah',
            'street' => 'Main',
            'building_identifier' => '10',
            'language' => 'en',
            'source' => 'phone',
            'send_initial_receipt' => false,
            'lines' => [['variant_id' => $variant->id, 'quantity' => 1]],
        ]);
        $order->forceFill([
            'paid_amount_agorot' => 12345,
            'requires_financial_review' => true,
            'financial_review_reason' => 'SECRET_FIN_REVIEW_NOTE',
        ])->save();

        $ordersOnlyStaff = $this->makeEmployee([]);
        $respRestricted = $this->actingAs($ordersOnlyStaff)->get(route('admin.orders.show', ['order' => $order, 'lang' => 'en']));
        $respRestricted->assertOk()
            ->assertDontSee('123.45 ILS')
            ->assertDontSee('SECRET_FIN_REVIEW_NOTE');

        $financeStaff = $this->makeEmployee(['payments.view']);
        $respAllowed = $this->actingAs($financeStaff)->get(route('admin.orders.show', ['order' => $order, 'lang' => 'en']));
        $respAllowed->assertOk()
            ->assertSee('123.45 ILS')
            ->assertSee('SECRET_FIN_REVIEW_NOTE');
    }

    public function test_admin_reports_reject_malformed_dates_with_422_instead_of_500(): void
    {
        $owner = $this->makeOwner();
        $this->actingAs($owner);

        foreach ([
            route('admin.dashboard', ['period' => 'custom', 'date_from' => 'not-a-date']),
            route('admin.reports.orders', ['date_from' => 'bad-date']),
            route('admin.reports.sales', ['date_to' => '99-99-9999']),
            route('admin.reports.financial', ['date_from' => 'bad']),
            route('admin.reports.employees', ['date_from' => 'bad']),
            route('admin.reports.orders.export', ['date_from' => 'bad']),
            route('admin.reports.financial.export', ['date_to' => 'bad']),
        ] as $url) {
            $this->getJson($url)->assertStatus(422);
        }
    }

    public function test_cross_employee_notifications_upload_spoofing_and_live_restore_are_blocked(): void
    {
        $owner = $this->makeOwner();
        $empA = $this->makeEmployee(['notifications.read_own', 'catalog.manage_media', 'backups.view', 'backups.restore']);
        $empB = $this->makeEmployee(['notifications.read_own']);

        $notifB = AdminNotification::forceCreate([
            'recipient_id' => $empB->id,
            'notification_type' => 'order_submitted',
            'event_key' => 'sec.test.order.submitted.'.$empB->id,
            'translation_key' => 'notifications.order_submitted',
            'translation_params' => ['order_number' => 'BW-SEC-1'],
            'entity_type' => 'order',
            'entity_id' => null,
            'required_permission' => null,
            'priority' => 'normal',
            'created_at' => now(),
        ]);

        // Employee A cannot mark Employee B's notification as read.
        $this->actingAs($empA)
            ->postJson(route('admin.notifications.read', $notifB))
            ->assertForbidden();

        // PHP script disguised with .png extension fails MIME/image validation.
        $catalog = app(CatalogService::class);
        $product = $catalog->createProduct([
            'internal_code' => 'SEC-IMG-1',
            'product_type' => 'perfume',
            'name_ar' => 'صورة',
            'name_en' => 'Image Product',
            'name_he' => 'תמונה',
            'slug_ar' => 'sec-img-ar',
            'slug_en' => 'sec-img-en',
            'slug_he' => 'sec-img-he',
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'variants' => [[
                'sku' => 'SEC-IMG-SKU',
                'label_ar' => '50 مل',
                'label_en' => '50 ml',
                'label_he' => '50 מ"ל',
                'retail_price' => '100.00',
                'wholesale_price' => '70.00',
                'is_active' => true,
            ]],
        ]);
        $tmpShell = tempnam(sys_get_temp_dir(), 'sec');
        file_put_contents($tmpShell, 'plain-text-spoofed-as-png-not-an-image');

        try {
            $fakeImage = new UploadedFile($tmpShell, 'spoof.png', 'image/png', null, true);
            $this->actingAs($empA)
                ->withHeaders(['Accept' => 'application/json'])
                ->post(route('admin.products.images.store', $product), ['images' => [$fakeImage]])
                ->assertStatus(422);
        } finally {
            @unlink($tmpShell);
        }

        // Live restore endpoint remains disabled with 503 even for backups.restore holder.
        $backup = BackupRecord::forceCreate([
            'backup_uuid' => '00000000-0000-4000-8000-000000000001',
            'backup_type' => 'manual',
            'status' => 'completed_verified',
            'filename' => 'dummy.zip',
            'disk_path' => storage_path('app/private/backups/dummy.zip'),
            'db_driver' => 'sqlite',
            'db_version' => '3',
            'verification_status' => 'verified',
            'created_by' => $owner->id,
        ]);
        $this->actingAs($owner)
            ->post(route('admin.backups.restore', $backup))
            ->assertStatus(503);
    }

    public function test_backup_restore_invalidates_prior_recovery_tokens_and_allows_new_tokens(): void
    {
        $tmpBackupDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bw-sec-restore-'.uniqid('', true);
        mkdir($tmpBackupDir, 0700, true);
        config(['backup.storage_path' => $tmpBackupDir]);

        try {
            $owner = $this->makeOwner();
            $customer = User::forceCreate([
                'name' => 'Recovery Customer',
                'email' => 'rec_restore@example.test',
                'phone' => '+970599223344',
                'phone_canonical' => '+970599223344',
                'password' => bcrypt('OldPassword123!'),
                'account_type' => 'customer',
                'active' => true,
            ]);

            $recovery = app(CustomerRecoveryService::class);
            $issuedOld = $recovery->issue($owner, $customer, [
                'verification_method' => 'established_phone_call',
                'verification_outcome' => 'verified',
                'reason' => 'Pre-restore reset',
                'staff_password' => 'SecretPass123!',
            ]);
            $oldToken = basename((string) parse_url($issuedOld['url'], PHP_URL_PATH));

            $backup = app(BackupService::class)->createBackup($owner, 'manual');
            app(RestoreService::class)->restore($owner, $backup);

            // Old token must be rejected and cannot reset password after restoration.
            $this->get(route('password.reset.token', ['token' => $oldToken]))
                ->assertRedirect(route('password.reset.form'));
            $this->post(route('password.reset.store'), [
                'password' => 'AttemptedOldReset123!',
                'password_confirmation' => 'AttemptedOldReset123!',
            ])->assertSessionHasErrors('token');
            $this->assertTrue(Hash::check('OldPassword123!', $customer->fresh()->password));

            // Newly issued token after restoration must work.
            $issuedNew = $recovery->issue($owner, $customer->fresh(), [
                'verification_method' => 'established_phone_call',
                'verification_outcome' => 'verified',
                'reason' => 'Post-restore reset',
                'staff_password' => 'SecretPass123!',
            ]);
            $newToken = basename((string) parse_url($issuedNew['url'], PHP_URL_PATH));

            $this->get(route('password.reset.token', ['token' => $newToken]))
                ->assertRedirect(route('password.reset.form'));

            $this->post(route('password.reset.store'), [
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])->assertRedirect(route('login'));

            $this->assertTrue(Hash::check('NewPassword123!', $customer->fresh()->password));
        } finally {
            foreach (glob($tmpBackupDir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($tmpBackupDir);
        }
    }
}
