<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::forceCreate([
            'name' => 'Owner',
            'username' => 'owner_inv',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    private function makeProduct(string $type = 'perfume'): Product
    {
        $suffix = uniqid();

        return app(CatalogService::class)->createProduct([
            'internal_code' => "INV-{$suffix}",
            'product_type' => $type,
            'name_ar' => "منتج {$suffix}",
            'name_en' => "Product {$suffix}",
            'name_he' => "מוצר {$suffix}",
            'slug_ar' => "inv-ar-{$suffix}",
            'slug_en' => "inv-en-{$suffix}",
            'slug_he' => "inv-he-{$suffix}",
            'stock_display_mode' => 'custom',
            'stock_display_quantity' => 5,
            'variants' => [
                [
                    'sku' => "INV-SKU-{$suffix}",
                    'label_ar' => 'قياسي',
                    'label_en' => 'Standard',
                    'label_he' => 'סטנדרטי',
                    'retail_price' => '100.00',
                    'wholesale_price' => '75.00',
                    'is_active' => true,
                ],
            ],
        ]);
    }

    public function test_stock_adjustments_record_movements_and_prevent_negative_inventory(): void
    {
        $owner = $this->makeOwner();
        $product = $this->makeProduct();
        $variant = $product->variants->first();

        $this->actingAs($owner)->post("/admin/inventory/{$variant->id}/adjust", [
            'movement_type' => 'addition',
            'quantity' => 10,
            'reason' => 'Supplier delivery',
            'idempotency_key' => 'key-1',
        ])->assertRedirect();

        $this->assertSame(10, $variant->fresh()->stock_quantity);

        $this->actingAs($owner)->post("/admin/inventory/{$variant->id}/adjust", [
            'movement_type' => 'reduction',
            'quantity' => 4,
            'reason' => 'Damaged units',
            'idempotency_key' => 'key-2',
        ])->assertRedirect();

        $this->assertSame(6, $variant->fresh()->stock_quantity);

        // Negative inventory is rejected
        $this->actingAs($owner)->post("/admin/inventory/{$variant->id}/adjust", [
            'movement_type' => 'reduction',
            'quantity' => 7,
            'reason' => 'Too much',
            'idempotency_key' => 'key-3',
        ])->assertSessionHasErrors('quantity');

        $this->assertSame(6, $variant->fresh()->stock_quantity);
    }

    public function test_duplicate_idempotency_key_does_not_create_duplicate_movement(): void
    {
        $owner = $this->makeOwner();
        $variant = $this->makeProduct()->variants->first();

        $this->actingAs($owner)->postJson("/admin/inventory/{$variant->id}/adjust", [
            'movement_type' => 'addition',
            'quantity' => 8,
            'reason' => 'Restock',
            'idempotency_key' => 'dup-key-123',
        ])->assertCreated();

        $this->actingAs($owner)->postJson("/admin/inventory/{$variant->id}/adjust", [
            'movement_type' => 'addition',
            'quantity' => 8,
            'reason' => 'Restock',
            'idempotency_key' => 'dup-key-123',
        ])->assertCreated();

        $this->assertSame(8, $variant->fresh()->stock_quantity);
        $this->assertSame(1, InventoryMovement::where('idempotency_key', 'dup-key-123')->count());

        $otherVariant = $this->makeProduct()->variants->first();
        $this->postJson("/admin/inventory/{$otherVariant->id}/adjust", [
            'movement_type' => 'addition',
            'quantity' => 8,
            'reason' => 'Restock',
            'idempotency_key' => 'dup-key-123',
        ])->assertConflict();
        $this->assertSame(0, $otherVariant->fresh()->stock_quantity);
    }

    public function test_custom_stock_display_never_exceeds_actual_stock(): void
    {
        $owner = $this->makeOwner();
        $product = $this->makeProduct();
        $variant = $product->variants->first();

        app(InventoryService::class)->adjust($owner, $variant, 'addition', 2, 'Small restock');
        $display = $variant->fresh()->stockDisplay($product);

        $this->assertSame('custom', $display['mode']);
        $this->assertSame(2, $display['quantity']);
    }

    public function test_gift_box_inventory_is_independent_of_perfume_inventory(): void
    {
        $owner = $this->makeOwner();
        $inventory = app(InventoryService::class);

        $perfume = $this->makeProduct('perfume');
        $giftBox = $this->makeProduct('gift_box');

        $perfumeVariant = $perfume->variants->first();
        $giftBoxVariant = $giftBox->variants->first();

        $inventory->adjust($owner, $perfumeVariant, 'addition', 10, 'Perfume stock');
        $inventory->adjust($owner, $giftBoxVariant, 'addition', 4, 'Gift box stock');

        $inventory->deductForOrder($owner, $giftBoxVariant, 2, 'Gift box order');

        $this->assertSame(2, $giftBoxVariant->fresh()->stock_quantity);
        $this->assertSame(10, $perfumeVariant->fresh()->stock_quantity);
    }

    public function test_stock_adjust_requires_stock_view_permission(): void
    {
        $employeeWithoutView = User::forceCreate([
            'name' => 'Emp',
            'username' => 'emp_noview',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'permissions' => ['stock.adjust'],
        ]);

        $variant = $this->makeProduct()->variants->first();

        $this->actingAs($employeeWithoutView)->post("/admin/inventory/{$variant->id}/adjust", [
            'movement_type' => 'addition',
            'quantity' => 5,
            'reason' => 'Unauthorized',
        ])->assertForbidden();
    }

    public function test_order_deduction_prevents_negative_stock(): void
    {
        $owner = $this->makeOwner();
        $variant = $this->makeProduct()->variants->first();

        $this->expectException(ValidationException::class);
        app(InventoryService::class)->deductForOrder($owner, $variant, 1, 'Order #1');
    }
}
