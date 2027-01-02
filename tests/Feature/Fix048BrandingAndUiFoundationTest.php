<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Fix048BrandingAndUiFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_renders_localized_brand_name_og_image_theme_color_badges_and_back_to_top(): void
    {
        $this->assertFileExists(public_path('og-default.png'));
        $this->assertFileExists(public_path('favicon.ico'));
        $this->assertFileExists(public_path('favicon.svg'));
        $this->assertFileExists(public_path('pwa-192.png'));

        // Arabic locale uses بلاك آند وايت
        $this->get('/?lang=ar')
            ->assertOk()
            ->assertSee('بلاك آند وايت')
            ->assertSee('data-bw-theme-color', false)
            ->assertSee('og-default.png', false)
            ->assertSee('data-f01-wish-count', false)
            ->assertSee('data-bw-back-to-top', false);

        // English locale uses Black & White
        $this->get('/?lang=en')
            ->assertOk()
            ->assertSee('Black &amp; White', false);
    }

    public function test_admin_layout_includes_theme_color_and_localized_brand_title(): void
    {
        $owner = User::create([
            'name' => 'Owner',
            'email' => 'owner-f48@bw.test',
            'username' => 'owner_f48',
            'password' => Hash::make('Secret#12345'),
            'account_type' => 'owner',
            'active' => true,
        ]);
        $owner->forceFill(['account_type' => 'owner', 'active' => true])->save();

        $this->actingAs($owner)
            ->withSession(['locale' => 'ar'])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('بلاك آند وايت')
            ->assertSee('data-bw-theme-color', false);
    }
}
