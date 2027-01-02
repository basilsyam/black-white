<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\Product;
use App\Models\User;
use App\Services\HomepageSectionService;
use App\Support\Cu03ExcelContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Cu04HomepageSectionsTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::forceCreate([
            'name' => 'CU04 Owner', 'username' => 'cu04-owner', 'password' => bcrypt('SecretPass123!'),
            'account_type' => 'owner', 'active' => true,
        ]);
    }

    private function data(): array
    {
        return [
            'name_ar' => 'عطور الصيف', 'name_en' => 'Summer Collection', 'name_he' => 'אוסף קיץ',
            'source' => 'mixed', 'banner_mode' => 'title', 'show_title' => true,
            'is_active' => true, 'product_limit' => 15, 'product_sort' => 'newest', 'sort_order' => 75,
        ];
    }

    public function test_core_sections_cannot_be_deleted_and_staff_needs_permission(): void
    {
        $owner = $this->owner();
        $core = HomepageSection::where('system_key', 'perfumes')->firstOrFail();
        $this->actingAs($owner)->deleteJson(route('admin.homepage-sections.destroy', $core))->assertUnprocessable();
        $this->assertDatabaseHas('homepage_sections', ['id' => $core->id]);
        $staff = User::forceCreate(['name' => 'Staff', 'username' => 'cu04-staff', 'password' => bcrypt('SecretPass123!'),
            'account_type' => 'employee', 'active' => true, 'permissions' => ['orders.view']]);
        $this->actingAs($staff)->postJson(route('admin.homepage-sections.store'), $this->data())->assertForbidden();
    }

    public function test_aliases_survive_rename_and_ambiguous_names_are_rejected(): void
    {
        $owner = $this->owner();
        $service = app(HomepageSectionService::class);
        $section = $service->save($owner, null, $this->data());
        $updated = $service->save($owner, $section, ['name_en' => 'Summer Edit']);
        $this->assertSame([$updated->id], $service->resolveNames(' summer   collection | אוסף קיץ | عطور الصيف | SUMMER EDIT '));
        $this->expectException(ValidationException::class);
        $service->save($owner, null, array_merge($this->data(), ['name_en' => 'Summer Collection']));
    }

    public function test_excel_contract_keeps_legacy_columns_and_rejects_unknown_sections(): void
    {
        $this->assertSame('related_product_skus', Cu03ExcelContract::COLUMN_KEYS[30]);
        $this->assertSame('home_sections', Cu03ExcelContract::COLUMN_KEYS[31]);
        $this->expectException(ValidationException::class);
        app(HomepageSectionService::class)->resolveNames('Missing section');
    }

    public function test_hiding_core_section_does_not_hide_catalog_route(): void
    {
        $owner = $this->owner();
        $section = HomepageSection::where('system_key', 'perfumes')->firstOrFail();
        app(HomepageSectionService::class)->save($owner, $section, ['is_active' => false]);
        $this->get(route('catalog.perfumes'))->assertOk();
        $this->assertDatabaseHas('homepage_sections', ['id' => $section->id, 'is_active' => false]);
    }

    public function test_editor_and_save_use_json_without_navigation(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->get(route('admin.homepage-sections.index'))->assertOk();
        $created = $this->postJson(route('admin.homepage-sections.store'), $this->data())->assertCreated();
        $section = HomepageSection::findOrFail($created->json('section.id'));
        $this->patchJson(route('admin.homepage-sections.update', $section), $this->data() + ['clear_products' => 1])
            ->assertOk()->assertJsonPath('section.id', $section->id);
    }

    public function test_obsolete_promotions_section_is_hidden_without_removing_its_configuration(): void
    {
        $owner = $this->owner();
        $legacy = HomepageSection::where('system_key', 'promotions')->firstOrFail();
        $this->actingAs($owner)->get(route('admin.homepage-sections.index'))
            ->assertOk()
            ->assertDontSee('data-id="'.$legacy->id.'"', false);
        $this->assertDatabaseHas('homepage_sections', ['id' => $legacy->id, 'system_key' => 'promotions']);
    }

    public function test_category_groups_require_each_group_and_include_descendants(): void
    {
        $makeCategory = fn ($code, $parent = null) => Category::forceCreate([
            'internal_code' => $code, 'parent_id' => $parent, 'name_en' => $code,
            'name_ar' => $code, 'name_he' => $code, 'slug_en' => $code,
            'slug_ar' => $code.'-ar', 'slug_he' => $code.'-he', 'is_visible' => true,
        ]);
        $gender = $makeCategory('gender');
        $men = $makeCategory('men', $gender->id);
        $women = $makeCategory('women', $gender->id);
        $season = $makeCategory('season');
        $summer = $makeCategory('summer', $season->id);
        $ids = [];
        foreach ([[$men->id, $summer->id], [$women->id], [$women->id, $summer->id]] as $i => $categories) {
            $product = Product::forceCreate([
                'internal_code' => 'CU04-CAT-'.$i, 'name_en' => 'Test '.$i,
                'name_ar' => 'Test '.$i, 'name_he' => 'Test '.$i,
                'slug_en' => 'test-'.$i, 'slug_ar' => 'test-ar-'.$i, 'slug_he' => 'test-he-'.$i,
                'product_type' => 'perfume', 'publication_status' => 'published', 'published_at' => now(),
                'hide_when_sold_out' => false,
            ]);
            $product->categories()->sync($categories);
            $product->variants()->create(['sku' => 'CU04-CAT-'.$i, 'label_en' => '50 ml',
                'label_ar' => '50', 'label_he' => '50', 'is_active' => true,
                'retail_price_agorot' => 10000, 'wholesale_price_agorot' => 8000, 'stock_quantity' => 5]);
            $ids[] = $product->id;
        }
        $service = app(HomepageSectionService::class);
        $section = $service->save($this->owner(), null, array_replace($this->data(), [
            'source' => 'automatic', 'filters' => ['category_ids' => [$gender->id, $summer->id]],
        ]));
        $this->assertEqualsCanonicalizing([$ids[0], $ids[2]], $service->products($section, 'retail')->pluck('id')->all());
    }
}
