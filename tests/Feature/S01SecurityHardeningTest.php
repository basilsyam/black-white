<?php

namespace Tests\Feature;

use App\Models\BackupRecord;
use App\Models\User;
use App\Services\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class S01SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_include_permissions_policy(): void
    {
        $response = $this->get('/info/about');

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }

    public function test_backup_delete_rejects_sibling_prefix_path(): void
    {
        $base = storage_path('framework/testing/s01-backup-'.uniqid());
        $managedRoot = $base.DIRECTORY_SEPARATOR.'backups';
        $siblingRoot = $base.DIRECTORY_SEPARATOR.'backups-sibling';
        File::ensureDirectoryExists($managedRoot);
        File::ensureDirectoryExists($siblingRoot);

        $victimFile = $siblingRoot.DIRECTORY_SEPARATOR.'do-not-delete.txt';
        File::put($victimFile, 'keep-me');

        config()->set('backup.storage_path', $managedRoot);

        $owner = User::factory()->create([
            'account_type' => 'owner',
            'active' => true,
        ]);

        $record = BackupRecord::create([
            'backup_uuid' => '00000000-0000-0000-0000-000000000001',
            'backup_type' => 'manual',
            'status' => 'completed_verified',
            'filename' => 'do-not-delete.txt',
            'disk_path' => $victimFile,
            'db_driver' => 'sqlite',
            'db_version' => '3',
            'verification_status' => 'verified',
            'created_by' => $owner->id,
        ]);

        try {
            app(BackupService::class)->deleteBackup($owner, $record);

            $this->assertFileExists($victimFile);
            $this->assertDatabaseMissing('backup_records', ['id' => $record->id]);
        } finally {
            File::deleteDirectory($base);
        }
    }

    public function test_guests_cannot_access_private_admin_or_account_endpoints(): void
    {
        foreach ([
            '/admin/dashboard',
            '/admin/backups',
            '/admin/customers',
            '/admin/orders',
            '/account/orders',
        ] as $path) {
            $this->get($path)->assertRedirect('/login');
        }
    }

    public function test_customer_cannot_access_admin_or_backup_endpoints(): void
    {
        $customer = User::factory()->create([
            'account_type' => 'customer',
            'active' => true,
        ]);

        $this->actingAs($customer)->get('/admin/dashboard')->assertForbidden();
        $this->actingAs($customer)->get('/admin/backups')->assertForbidden();
        $this->actingAs($customer)->get('/admin/customers')->assertForbidden();
    }

    public function test_trusted_proxy_headers_enable_https_detection_and_hsts(): void
    {
        $response = $this->withHeaders([
            'X-Forwarded-For' => '203.0.113.55',
            'X-Forwarded-Proto' => 'https',
        ])->get('/info/about');

        $response->assertOk();
        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $this->assertSame('203.0.113.55', request()->ip());
        $this->assertTrue(request()->isSecure());
    }

    public function test_order_editor_asset_escapes_dynamic_html_fields(): void
    {
        $source = File::get(resource_path('js/order-editor.js'));

        $this->assertStringContainsString('escapeHtml(d.product_name)', $source);
        $this->assertStringContainsString('escapeHtml(d.variant_name)', $source);
        $this->assertStringContainsString('escapeHtml(v.actor_name)', $source);
        $this->assertStringContainsString('escapeHtml(v.reason)', $source);
    }
}
