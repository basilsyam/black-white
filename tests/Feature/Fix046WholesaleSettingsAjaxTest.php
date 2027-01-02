<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WholesaleSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Fix046WholesaleSettingsAjaxTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_update_wholesale_settings_via_ajax_without_reload(): void
    {
        $owner = User::create([
            'name' => 'Owner',
            'email' => 'owner-f46@bw.test',
            'username' => 'owner_f46',
            'password' => Hash::make('Secret#12345'),
            'account_type' => 'owner',
            'active' => true,
        ]);
        $owner->forceFill(['account_type' => 'owner', 'active' => true])->save();

        $setting = WholesaleSetting::current();

        // Page renders AJAX attributes
        $this->actingAs($owner)
            ->get(route('admin.wholesale-settings.index'))
            ->assertOk()
            ->assertSee('data-wholesale-settings-form', false)
            ->assertSee('data-no-pending', false);

        // Invalid password returns 422 JSON without changing settings
        $this->actingAs($owner)
            ->patchJson(route('admin.wholesale-settings.update'), [
                'is_enabled' => '1',
                'min_order_ils' => '500.00',
                'retail_perfume_limit' => 5,
                'version' => $setting->version,
                'staff_password' => 'WrongPass',
            ])
            ->assertUnprocessable();

        // Valid update returns JSON with incremented version & updated values
        $this->actingAs($owner)
            ->patchJson(route('admin.wholesale-settings.update'), [
                'is_enabled' => '1',
                'min_order_ils' => '500.00',
                'retail_perfume_limit' => 6,
                'version' => $setting->version,
                'staff_password' => 'Secret#12345',
            ])
            ->assertOk()
            ->assertJsonPath('is_enabled', true)
            ->assertJsonPath('min_order_agorot', 50000)
            ->assertJsonPath('retail_perfume_limit', 6)
            ->assertJsonPath('version', $setting->version + 1);
    }
}
