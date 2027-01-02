<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class Fix030InventoryManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'FIX030 Owner',
            'username' => 'fix030-owner',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeVariant(int $stock = 9, string $sku = 'INV-001'): ProductVariant
    {
        $product = Product::create([
            'product_type' => 'perfume',
            'audience' => 'retail',
            'publication_status' => 'published',
            'internal_code' => 'PRD-'.Str::upper(Str::random(6)),
            'slug_ar' => 'inv-ar-'.Str::random(5),
            'slug_en' => 'inv-en-'.Str::random(5),
            'slug_he' => 'inv-he-'.Str::random(5),
            'name_ar' => 'عطر مخزون',
            'name_en' => 'Inventory Perfume',
            'name_he' => 'בושם מלאי',
            'is_visible' => true,
        ]);

        return ProductVariant::create([
            'product_id' => $product->id,
            'sku' => $sku,
            'label_ar' => '100 مل',
            'label_en' => '100ml',
            'label_he' => '100 מ"ל',
            'retail_price_agorot' => 15000,
            'stock_quantity' => $stock,
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    public function test_addition_reduction_correction_idempotency_and_validation(): void
    {
        $owner = $this->makeOwner();
        $variant = $this->makeVariant(9, 'INV-TEST-01');

        // 9 + 5 = 14
        $addKey = (string) Str::uuid();
        $res1 = $this->actingAs($owner)->postJson(route('admin.inventory.adjust', $variant), [
            'movement_type' => 'addition',
            'quantity' => 5,
            'reason' => 'Restock shipment',
            'idempotency_key' => $addKey,
        ])->assertCreated();
        $this->assertSame(14, $res1->json('variant.stock_quantity'));

        // Duplicate click with same idempotency_key does not double-add
        $this->actingAs($owner)->postJson(route('admin.inventory.adjust', $variant), [
            'movement_type' => 'addition',
            'quantity' => 5,
            'reason' => 'Restock shipment',
            'idempotency_key' => $addKey,
        ])->assertCreated();
        $this->assertSame(14, $variant->fresh()->stock_quantity);

        // 14 - 3 = 11
        $res2 = $this->actingAs($owner)->postJson(route('admin.inventory.adjust', $variant), [
            'movement_type' => 'reduction',
            'quantity' => 3,
            'reason' => 'Damaged units',
        ])->assertCreated();
        $this->assertSame(11, $res2->json('variant.stock_quantity'));

        // Correction to 9
        $res3 = $this->actingAs($owner)->postJson(route('admin.inventory.adjust', $variant), [
            'movement_type' => 'correction',
            'quantity' => 9,
            'reason' => 'Cycle count',
        ])->assertCreated();
        $this->assertSame(9, $res3->json('variant.stock_quantity'));

        // Reject negative quantity, reduction > stock, and missing reason
        $this->actingAs($owner)->postJson(route('admin.inventory.adjust', $variant), [
            'movement_type' => 'addition',
            'quantity' => -2,
            'reason' => 'Bad',
        ])->assertUnprocessable();

        $this->actingAs($owner)->postJson(route('admin.inventory.adjust', $variant), [
            'movement_type' => 'reduction',
            'quantity' => 99,
            'reason' => 'Too much',
        ])->assertUnprocessable();

        $this->actingAs($owner)->postJson(route('admin.inventory.adjust', $variant), [
            'movement_type' => 'addition',
            'quantity' => 1,
            'reason' => '',
        ])->assertUnprocessable();

        // Zero stock correction allowed when no reservations exist
        $this->actingAs($owner)->postJson(route('admin.inventory.adjust', $variant), [
            'movement_type' => 'correction',
            'quantity' => 0,
            'reason' => 'Cleared out',
        ])->assertCreated();
        $this->assertSame(0, $variant->fresh()->stock_quantity);

        $this->assertSame(4, InventoryMovement::where('variant_id', $variant->id)->count());
    }

    public function test_new_order_does_not_reserve_stock_and_adjustments_require_permission(): void
    {
        $owner = $this->makeOwner();
        $staff = User::forceCreate([
            'name' => 'No Stock Staff',
            'username' => 'no-stock-staff',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'permissions' => ['orders.view'],
        ]);
        $variant = $this->makeVariant(10, 'INV-RES-01');

        $regionId = DB::table('delivery_regions')->insertGetId([
            'identifier' => 'ramallah',
            'name_ar' => 'رام الله', 'name_en' => 'Ramallah', 'name_he' => 'רמאללה',
            'delivery_fee_agorot' => 0, 'is_active' => true, 'sort_order' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $order = Order::forceCreate([
            'order_number' => 'ORD-RES-1',
            'public_reference' => 'PUB-RES-1',
            'customer_audience' => 'retail',
            'customer_name' => 'Test',
            'phone_normalized' => '+970599000001',
            'phone_display' => '0599000001',
            'delivery_region_id' => $regionId,
            'delivery_region_snapshot' => ['name_en' => 'Ramallah'],
            'governorate' => 'Ramallah',
            'street' => 'Main St',
            'building_identifier' => '1',
            'language' => 'en',
            'status' => 'new',
            'payment_status' => 'unpaid',
            'original_merchandise_agorot' => 15000,
            'delivery_fee_agorot' => 0,
            'final_total_agorot' => 15000,
            'accepted_quote_fingerprint' => str_repeat('a', 64),
            'submitted_at' => now(),
        ]);
        OrderItem::forceCreate([
            'order_id' => $order->id,
            'product_id' => $variant->product_id,
            'variant_id' => $variant->id,
            'sku' => $variant->sku,
            'product_type' => 'perfume',
            'product_name' => 'Perfume',
            'variant_name' => '100ml',
            'quantity' => 4,
            'confirmed_quantity' => 0,
            'original_unit_price_agorot' => 15000,
            'promotional_unit_price_agorot' => 15000,
            'final_unit_price_agorot' => 15000,
            'line_subtotal_agorot' => 60000,
            'final_line_total_agorot' => 60000,
        ]);

        // A new order does not reserve stock before it is confirmed.
        $this->actingAs($owner)->postJson(route('admin.inventory.adjust', $variant), [
            'movement_type' => 'reduction',
            'quantity' => 7,
            'reason' => 'Damaged stock',
        ])->assertCreated();

        $this->assertSame(3, $variant->fresh()->stock_quantity);
        // Corrections can reflect actual stock, even when a new order asks for more.
        $this->actingAs($owner)->postJson(route('admin.inventory.adjust', $variant), [
            'movement_type' => 'correction',
            'quantity' => 2,
            'reason' => 'Physical count',
        ])->assertCreated();
        $this->assertSame(2, $variant->fresh()->stock_quantity);

        // Staff without stock.adjust is forbidden
        $this->actingAs($staff)->postJson(route('admin.inventory.adjust', $variant), [
            'movement_type' => 'addition',
            'quantity' => 1,
            'reason' => 'Unauthorized',
        ])->assertForbidden();

        // History page renders with filters
        $this->actingAs($owner)->get(route('admin.inventory.history', ['source' => 'manual']))->assertOk();
    }
}
