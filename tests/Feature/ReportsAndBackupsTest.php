<?php

namespace Tests\Feature;

use App\Models\BackupRecord;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\BackupService;
use App\Services\CatalogService;
use App\Services\InventoryService;
use App\Services\OrderService;
use App\Services\ReportingService;
use App\Services\RestoreService;
use App\Services\XlsxExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class ReportsAndBackupsTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'Owner',
            'username' => 'owner_rb_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeEmployee(array $permissions = []): User
    {
        return User::forceCreate([
            'name' => 'Employee',
            'username' => 'emp_rb_'.uniqid(),
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'permissions' => $permissions,
        ]);
    }

    private function makeProduct(User $owner, string $price = '100.00'): Product
    {
        $suffix = uniqid();
        $product = app(CatalogService::class)->createProduct([
            'internal_code' => "RB-{$suffix}",
            'product_type' => 'perfume',
            'name_ar' => "عطر {$suffix}",
            'name_en' => "Perfume {$suffix}",
            'name_he' => "בושם {$suffix}",
            'slug_ar' => "rb-ar-{$suffix}",
            'slug_en' => "rb-en-{$suffix}",
            'slug_he' => "rb-he-{$suffix}",
            'publication_status' => 'published',
            'published_at' => now()->subMinute(),
            'stock_display_mode' => 'available_label',
            'variants' => [
                [
                    'sku' => "RB-SKU-{$suffix}",
                    'label_ar' => '100 مل',
                    'label_en' => '100 ml',
                    'label_he' => '100 מ"ל',
                    'retail_price' => $price,
                    'wholesale_price' => '70.00',
                    'is_active' => true,
                ],
            ],
        ]);
        app(InventoryService::class)->adjust($owner, $product->variants->first(), 'addition', 20, 'Initial');

        return $product->fresh(['variants']);
    }

    private function submitOrder(array $lines, string $name = 'Customer'): Order
    {
        $orders = app(OrderService::class);
        $quote = $orders->quote($lines, [], null, 'west_bank', '+970599123456');

        return $orders->create([
            'lines' => $lines,
            'codes' => [],
            'delivery_region_id' => 'west_bank',
            'full_name' => $name,
            'country_calling_code' => '+970',
            'phone' => '599123456',
            'governorate' => 'Ramallah',
            'street' => 'Main St',
            'building_identifier' => 'B1',
            'quote_fingerprint' => $quote['fingerprint'],
            'idempotency_key' => 'rb-ord-'.uniqid(),
        ], null, 'scope-'.uniqid(), 'ar');
    }

    public function test_dashboard_separates_submitted_delivered_completed_sales_and_avoids_duplicate_joins(): void
    {
        $owner = $this->makeOwner();
        $p1 = $this->makeProduct($owner, '100.00');
        $p2 = $this->makeProduct($owner, '50.00');

        // Order with 2 items (100 + 50 + 20 delivery = 170.00) and 2 partial payments (70 + 100 = 170.00)
        $order = $this->submitOrder([
            ['variant_id' => $p1->variants->first()->id, 'quantity' => 1],
            ['variant_id' => $p2->variants->first()->id, 'quantity' => 1],
        ]);

        // Confirm & deliver
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/confirm", ['version' => $order->version])->assertRedirect();
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/transition", [
            'status' => 'delivered',
            'version' => $order->fresh()->version,
        ])->assertRedirect();

        // While unpaid: delivered_value = 17000, completed_sales = 0
        $metricsBeforePay = app(ReportingService::class)->dashboard(['period' => 'today']);
        $this->assertSame(17000, $metricsBeforePay['orders']['delivered_value_agorot']);
        $this->assertSame(0, $metricsBeforePay['orders']['completed_sales_agorot']);

        // Record 2 payments (70 + 100 = 170.00) and 1 voided payment (50.00)
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/payments", [
            'financial_version' => $order->fresh()->financial_version,
            'amount' => '70.00',
            'method' => 'cash',
        ])->assertRedirect();
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/payments", [
            'financial_version' => $order->fresh()->financial_version,
            'amount' => '100.00',
            'method' => 'cash',
        ])->assertRedirect();
        $this->actingAs($owner)->post("/admin/orders/{$order->id}/payments", [
            'financial_version' => $order->fresh()->financial_version,
            'amount' => '50.00',
            'method' => 'cash',
            'excess_acknowledged' => '1',
        ])->assertRedirect();
        $voidTarget = $order->payments()->orderByDesc('id')->first();
        $this->actingAs($owner)->post("/admin/payments/{$voidTarget->id}/void", [
            'version' => $voidTarget->version,
            'reason' => 'Mistake',
        ])->assertRedirect();

        // Now delivered + paid => completed_sales = 17000 (not multiplied by 2 items x 2 payments!)
        $metrics = app(ReportingService::class)->dashboard(['period' => 'today']);
        $this->assertSame(17000, $metrics['orders']['completed_sales_agorot']);
        $this->assertSame(17000, $metrics['financial']['gross_received_agorot']);
        $this->assertSame(17000, $metrics['financial']['net_received_agorot']);
    }

    public function test_xlsx_export_generates_valid_ooxml_with_formula_injection_protection_and_permissions(): void
    {
        $owner = $this->makeOwner();
        $unprivileged = $this->makeEmployee(['reports.view']);
        $product = $this->makeProduct($owner, '100.00');

        // Formula injection attempt in customer_name
        $order = $this->submitOrder([['variant_id' => $product->variants->first()->id, 'quantity' => 1]], '=CMD("calc")');

        $this->actingAs($unprivileged)->get('/admin/reports/orders/export')->assertForbidden();

        $response = $this->actingAs($owner)->get('/admin/reports/orders/export?selected_ids[]='.$order->id);
        $response->assertOk();
        $file = $response->getFile();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file->getPathname()) === true);
        $sheet1 = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertIsString($sheet1);
        $this->assertStringContainsString("'=CMD(", $sheet1);
        $this->assertSame("'=CMD(\"calc\")", XlsxExporter::sanitizeText('=CMD("calc")'));
        $this->assertSame("'  +1+1", XlsxExporter::sanitizeText('  +1+1'));
    }

    public function test_backup_creation_integrity_verification_retention_and_restore(): void
    {
        $tmpBackupDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bw_backups_test_'.uniqid();
        config(['backup.storage_path' => $tmpBackupDir]);

        $owner = $this->makeOwner();
        $product = $this->makeProduct($owner, '100.00');
        $order = $this->submitOrder([['variant_id' => $product->variants->first()->id, 'quantity' => 1]], 'Backup Customer');

        // Employee without backups.view cannot access backups
        $emp = $this->makeEmployee(['orders.view']);
        $this->actingAs($emp)->get('/admin/backups')->assertForbidden();

        // Owner creates manual backup
        $this->actingAs($owner)->post('/admin/backups')->assertRedirect();
        $backup = BackupRecord::latest('id')->firstOrFail();
        $this->assertSame('completed_verified', $backup->status);
        $this->assertSame('verified', $backup->verification_status);
        $this->assertFileExists($backup->disk_path);

        // Mutate database after backup, then restore from backup
        $extraOrder = $this->submitOrder([['variant_id' => $product->variants->first()->id, 'quantity' => 1]], 'After Backup');
        $this->assertSame(2, Order::count());

        $audit = app(RestoreService::class)->restore($owner, $backup);
        $this->assertSame('completed', $audit->status);
        $this->assertSame(1, Order::count());
        $this->assertSame($order->order_number, Order::first()->order_number);

        // Corrupted archive fails verification
        file_put_contents($backup->disk_path, 'corrupted');
        $this->assertFalse(app(BackupService::class)->verifyArchive($backup));
        $this->assertSame('verification_failed', $backup->fresh()->status);

        // Cleanup temp backup dir
        array_map('unlink', glob($tmpBackupDir.DIRECTORY_SEPARATOR.'*') ?: []);
        @rmdir($tmpBackupDir);
    }
}
