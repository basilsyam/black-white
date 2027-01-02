<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\DeliveryRegion;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\ClassificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerQaFix01Test extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::forceCreate([
            'name' => 'QA Fix Owner',
            'username' => 'oqf_owner',
            'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);
    }

    public function test_fix_002_and_004_global_search_removed_and_orders_table_localized(): void
    {
        $region = DeliveryRegion::firstOrCreate(
            ['identifier' => 'west_bank'],
            [
                'name_ar' => 'الضفة',
                'name_en' => 'West Bank',
                'name_he' => 'גדה',
                'delivery_fee_agorot' => 2000,
                'is_active' => true,
            ]
        );

        Order::create([
            'order_number' => 'BW-OQF-1',
            'public_reference' => 'PUB-OQF-1',
            'source' => 'website',
            'language' => 'ar',
            'customer_audience' => 'wholesale',
            'customer_name' => 'Test Buyer',
            'phone_raw' => '+970599111222',
            'phone_display' => '+970599111222',
            'phone_normalized' => '+970599111222',
            'delivery_region_id' => $region->id,
            'delivery_region_snapshot' => ['name_ar' => 'الضفة', 'name_en' => 'West Bank', 'name_he' => 'גדה', 'fee_agorot' => 2000],
            'governorate' => 'Ramallah',
            'street' => 'Main',
            'building_identifier' => '1',
            'status' => 'new',
            'payment_status' => 'unpaid',
            'original_merchandise_agorot' => 10000,
            'delivery_fee_agorot' => 2000,
            'final_total_agorot' => 12000,
            'accepted_quote_fingerprint' => str_repeat('a', 64),
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->owner);
        $res = $this->withSession(['locale' => 'ar'])->get(route('admin.orders.index'))->assertOk();
        $html = $res->getContent();

        // FIX-002: global header search removed
        $this->assertStringNotContainsString('admin-global-search', $html);
        // FIX-003: async list container present
        $this->assertStringContainsString('data-admin-async-list', $html);
        // FIX-004: translated values rendered in Arabic
        $this->assertStringContainsString('جملة', $html);
        $this->assertStringContainsString('غير مدفوع', $html);
        $this->assertStringContainsString('الموقع الإلكتروني', $html);
    }

    public function test_fix_001_admin_product_search_supports_sku_barcode_and_brand(): void
    {
        $brand = Brand::create([
            'internal_code' => 'BR-OQF',
            'name_ar' => 'شانيل',
            'name_en' => 'Chanel',
            'name_he' => 'שאנל',
            'slug_ar' => 'chanel-ar',
            'slug_en' => 'chanel-en',
            'slug_he' => 'chanel-he',
            'is_visible' => true,
        ]);

        $product = Product::create([
            'internal_code' => 'INT-OQF-1',
            'group_code' => 'GRP-OQF-1',
            'audience' => 'both',
            'product_type' => 'perfume',
            'brand_id' => $brand->id,
            'name_ar' => 'بلو دو شانيل',
            'name_en' => 'Bleu de Chanel',
            'name_he' => 'בלו דה שאנל',
            'slug_ar' => 'bleu-ar',
            'slug_en' => 'bleu-en',
            'slug_he' => 'bleu-he',
        ]);
        $product->variants()->create([
            'sku' => 'OQF-SKU-991',
            'barcode' => '00729991',
            'label_ar' => '100 مل',
            'label_en' => '100 ml',
            'label_he' => '100 מ"ל',
            'retail_price_agorot' => 30000,
            'wholesale_price_agorot' => 22000,
            'stock_quantity' => 5,
        ]);

        $this->actingAs($this->owner);

        // Search by SKU
        $this->get(route('admin.products.index', ['q' => 'OQF-SKU-991']))->assertOk()->assertSee('INT-OQF-1');
        // Search by barcode
        $this->get(route('admin.products.index', ['q' => '00729991']))->assertOk()->assertSee('INT-OQF-1');
        // Search by brand
        $this->get(route('admin.products.index', ['q' => 'Chanel']))->assertOk()->assertSee('INT-OQF-1');
    }

    public function test_fix_005_manual_form_saves_notes_classifications_related_and_blocks_offer_conflict(): void
    {
        $cls = app(ClassificationService::class);
        $group = $cls->createGroup(['code' => 'season', 'name_ar' => 'الموسم', 'name_en' => 'Season', 'name_he' => 'עונה']);
        $val = $cls->createValue($group, ['code' => 'winter', 'name_ar' => 'شتوي', 'name_en' => 'Winter', 'name_he' => 'חורף']);

        $cat = Category::create([
            'internal_code' => 'CAT-OQF',
            'name_ar' => 'عطور',
            'name_en' => 'Perfumes',
            'name_he' => 'בשמים',
            'slug_ar' => 'cat-oqf-ar',
            'slug_en' => 'cat-oqf-en',
            'slug_he' => 'cat-oqf-he',
            'is_visible' => true,
        ]);

        $target = Product::create([
            'internal_code' => 'REL-TARGET-1',
            'product_type' => 'perfume',
            'audience' => 'both',
            'name_ar' => 'هدف مرتبط',
            'name_en' => 'Related Target',
            'name_he' => 'יעד קשור',
            'slug_ar' => 'rel-t-ar',
            'slug_en' => 'rel-t-en',
            'slug_he' => 'rel-t-he',
        ]);

        $this->actingAs($this->owner);

        // Form renders cleanly with CU03 sections
        $createHtml = $this->get(route('admin.products.create'))->assertOk()->getContent();
        $this->assertStringContainsString('data-fragrance-notes-wrap', $createHtml);
        $this->assertStringContainsString('data-related-picker', $createHtml);

        // Create manually with notes + classification + related + barcode + discount
        $this->post(route('admin.products.store'), [
            'product_type' => 'perfume',
            'group_code' => 'GRP-MAN-1',
            'audience' => 'both',
            'name_en' => 'Manual CU03 Perfume',
            'name_ar' => 'عطر يدوي',
            'name_he' => 'בושם ידני',
            'category_ids' => [$cat->id],
            'classification_value_ids' => [$val->id],
            'related_product_ids' => [$target->id],
            'specifications' => [
                'top_notes_ar' => 'زعفران',
                'top_notes_en' => 'Saffron',
            ],
            'stock_display_mode' => 'available_label',
            'variants' => [[
                'sku' => 'MAN-SKU-01',
                'barcode' => '00112233',
                'label_ar' => '100 مل',
                'label_en' => '100 ml',
                'label_he' => '100 ml',
                'retail_price' => '250.00',
                'wholesale_price' => '180.00',
                'retail_discount' => '10',
                'wholesale_discount' => '5',
                'stock_quantity' => 12,
            ]],
        ])->assertRedirect();

        $created = Product::where('group_code', 'GRP-MAN-1')->firstOrFail();
        $this->assertSame('Saffron', $created->fragranceNotesForLocale('en')['top']);
        $this->assertNull($created->fragranceNotesForLocale('he'));
        $this->assertTrue($created->classificationValues->contains('id', $val->id));
        $this->assertTrue($created->relatedProducts->contains('id', $target->id));

        // Active wholesale offer blocks changing audience to retail-only
        $offer = Offer::create([
            'name_ar' => 'عرض جملة',
            'name_en' => 'Wholesale Offer',
            'name_he' => 'מבצע סיטונאות',
            'collection_type' => 'offer',
            'scope_type' => 'products',
            'retail_enabled' => false,
            'wholesale_enabled' => true,
            'wholesale_method' => 'percentage',
            'wholesale_amount' => 10,
            'status' => 'active',
        ]);
        $offer->products()->attach($created->id);

        $created->variants()->update(['wholesale_price_agorot' => null, 'wholesale_discount_bps' => 0]);
        $this->patch(route('admin.products.update', $created), [
            'product_type' => 'perfume',
            'name_en' => 'Manual CU03 Perfume',
            'audience' => 'retail',
            'stock_display_mode' => 'available_label',
            'version' => $created->version,
        ])->assertSessionHasErrors('audience');
    }
}
