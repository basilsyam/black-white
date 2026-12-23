<?php

namespace Tests\Integration;

use App\Models\Banner;
use App\Models\MediaAsset;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\BackupService;
use App\Services\CatalogService;
use App\Services\CouponService;
use App\Services\InventoryService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\RestoreService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class BackupRestoreIntegrationTest extends MysqlTestCase
{
    private string $backupDirectory;

    private string $sourceMediaDirectory;

    private string $targetMediaDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->backupDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bw-backup-'.uniqid('', true);
        $this->sourceMediaDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bw-source-media-'.uniqid('', true);
        $this->targetMediaDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bw-target-media-'.uniqid('', true);
        mkdir($this->backupDirectory, 0700, true);
        mkdir($this->sourceMediaDirectory, 0700, true);
        mkdir($this->targetMediaDirectory, 0700, true);

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => (int) (getenv('BW_CONCURRENCY_PORT') ?: 33317),
            'database.connections.mysql.database' => 'black_white_backup_src',
            'database.connections.mysql.username' => 'root',
            'database.connections.mysql.password' => '',
            'database.connections.backup_target' => [
                'driver' => 'mysql',
                'host' => '127.0.0.1',
                'port' => (int) (getenv('BW_CONCURRENCY_PORT') ?: 33317),
                'database' => 'black_white_backup_target',
                'username' => 'root',
                'password' => '',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'strict' => true,
                'engine' => null,
            ],
            'backup.storage_path' => $this->backupDirectory,
            'filesystems.disks.public.root' => $this->sourceMediaDirectory,
        ]);
        DB::purge('mysql');
        DB::purge('backup_target');
        Storage::forgetDisk('public');

        Artisan::call('migrate:fresh', ['--database' => 'mysql', '--force' => true]);
        Artisan::call('migrate:fresh', ['--database' => 'backup_target', '--force' => true]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->backupDirectory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            unlink($file);
        }
        $this->removeDirectory($this->sourceMediaDirectory);
        $this->removeDirectory($this->targetMediaDirectory);
        @rmdir($this->backupDirectory);

        parent::tearDown();
    }

    public function test_isolated_mariadb_backup_restore_preserves_database_and_media(): void
    {
        $owner = User::forceCreate([
            'name' => 'Backup Owner',
            'username' => 'backup_owner',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
        $employee = User::forceCreate([
            'name' => 'Backup Employee',
            'username' => 'backup_employee',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'permissions' => ['orders.view', 'payments.view'],
        ]);

        $product = app(CatalogService::class)->createProduct([
            'internal_code' => 'BACKUP-PRODUCT',
            'product_type' => 'perfume',
            'name_ar' => 'عطر النسخة',
            'name_en' => 'Backup Perfume',
            'name_he' => 'בושם גיבוי',
            'slug_ar' => 'backup-ar',
            'slug_en' => 'backup-en',
            'slug_he' => 'backup-he',
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [[
                'sku' => 'BACKUP-SKU',
                'label_ar' => '100 مل',
                'label_en' => '100 ml',
                'label_he' => '100 מ"ל',
                'retail_price' => '100.00',
                'wholesale_price' => '70.00',
                'is_active' => true,
            ]],
        ]);
        app(InventoryService::class)->adjust($owner, $product->variants->first(), 'addition', 5, 'Backup stock');

        Storage::disk('public')->put('backup/product.jpg', 'product-media');
        Storage::disk('public')->put('backup/banner.jpg', 'banner-media');
        $productMedia = MediaAsset::create([
            'disk' => 'public',
            'original_filename' => 'product.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 12,
            'width' => 400,
            'height' => 400,
            'variants' => ['detail' => ['path' => 'backup/product.jpg', 'width' => 400, 'height' => 400]],
            'checksum' => hash('sha256', 'product-media'),
            'uploaded_by' => $owner->id,
        ]);
        $bannerMedia = MediaAsset::create([
            'disk' => 'public',
            'original_filename' => 'banner.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 11,
            'width' => 800,
            'height' => 400,
            'variants' => ['desktop' => ['path' => 'backup/banner.jpg', 'width' => 800, 'height' => 400]],
            'checksum' => hash('sha256', 'banner-media'),
            'uploaded_by' => $owner->id,
        ]);
        ProductImage::create([
            'product_id' => $product->id,
            'media_asset_id' => $productMedia->id,
            'path' => 'backup/product.jpg',
            'width' => 400,
            'height' => 400,
            'alt_en' => 'Backup Perfume',
            'is_primary' => true,
            'sort_order' => 0,
        ]);
        Banner::create([
            'desktop_media_id' => $bannerMedia->id,
            'title_en' => 'Backup Banner',
            'destination_type' => 'none',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        app(CouponService::class)->createCoupon($owner, [
            'code' => 'BACKUP10',
            'name' => 'Backup Coupon',
            'type' => 'merchandise',
            'audience' => 'retail',
            'retail_method' => 'percentage',
            'retail_value' => 1000,
            'scope_type' => 'all',
            'status' => 'active',
            'max_uses' => 1,
        ]);
        $lines = [['variant_id' => $product->variants->first()->id, 'quantity' => 1]];
        $orderService = app(OrderService::class);
        $quote = $orderService->quote($lines, ['BACKUP10'], null, 'west_bank', '970599123456');
        $order = $orderService->create([
            'lines' => $lines,
            'codes' => ['BACKUP10'],
            'delivery_region_id' => 'west_bank',
            'full_name' => 'Backup Customer',
            'country_calling_code' => '+970',
            'phone' => '599123456',
            'governorate' => 'Ramallah',
            'street' => 'Main Street',
            'building_identifier' => 'B1',
            'quote_fingerprint' => $quote['fingerprint'],
            'idempotency_key' => 'backup-order',
            'policy_acknowledged' => true, 'terms_version' => config('policy.versions.terms'), 'returns_version' => config('policy.versions.returns'), 'privacy_version' => config('policy.versions.privacy'),
        ], null, hash('sha256', 'session:backup'), 'en');
        app(PaymentService::class)->recordPayment($owner, $order, [
            'amount' => '110.00',
            'method' => 'cash',
            'idempotency_key' => 'backup-payment',
        ], 1);

        $offerId = DB::table('offers')->insertGetId([
            'name_ar' => 'عرض', 'name_en' => 'Backup offer', 'name_he' => 'מבצע',
            'scope_type' => 'all', 'retail_enabled' => true, 'retail_method' => 'percentage', 'retail_value' => 1000,
        ]);
        DB::table('offer_variant_allocations')->insert([
            'variant_id' => $product->variants->first()->id, 'audience' => 'retail', 'offer_id' => $offerId, 'is_active' => true,
        ]);
        DB::table('refund_reviews')->insert([
            'order_id' => $order->id, 'status' => 'pending', 'reason' => 'Backup fixture',
            'requested_amount_agorot' => 500, 'gross_received_snapshot_agorot' => 11000,
            'net_received_snapshot_agorot' => 11000, 'order_financial_version' => $order->fresh()->financial_version,
            'requested_by' => $owner->id, 'requested_at' => now(),
        ]);

        $backup = app(BackupService::class)->createBackup($owner, 'manual');
        $this->assertSame('completed_verified', $backup->status);
        $this->assertSame('verified', $backup->verification_status);

        config(['filesystems.disks.public.root' => $this->targetMediaDirectory]);
        Storage::forgetDisk('public');
        $audit = app(RestoreService::class)->restore($owner, $backup, 'backup_target');

        $this->assertSame('completed', $audit->status);
        $target = DB::connection('backup_target');
        $this->assertSame(1, $target->table('orders')->count());
        $this->assertSame(1, $target->table('order_payments')->count());
        $this->assertEquals(1, $target->table('offer_variant_allocations')->value('active_slot'));
        $this->assertEquals(1, $target->table('refund_reviews')->value('active_slot'));
        $this->assertSame(1, $target->table('inventory_movements')->count());
        $this->assertSame(1, $target->table('coupon_reservations')->count());
        $this->assertSame(1, $target->table('product_images')->count());
        $this->assertSame(1, $target->table('banners')->count());
        $this->assertSame(1, $target->table('users')->where('account_type', 'employee')->count());
        $this->assertSame(1, $target->table('users')->where('username', 'backup_employee')->count());
        $this->assertTrue(Storage::disk('public')->exists('backup/product.jpg'));
        $this->assertTrue(Storage::disk('public')->exists('backup/banner.jpg'));
        $this->assertSame('product-media', Storage::disk('public')->get('backup/product.jpg'));
        $this->assertSame('banner-media', Storage::disk('public')->get('backup/banner.jpg'));
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        foreach (glob($directory.DIRECTORY_SEPARATOR.'*') ?: [] as $entry) {
            if (is_dir($entry)) {
                $this->removeDirectory($entry);
            } else {
                unlink($entry);
            }
        }
        rmdir($directory);
    }
}
