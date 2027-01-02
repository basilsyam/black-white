<?php

namespace Tests\Feature;

use App\Mail\StaffPasswordResetMail;
use App\Models\StaffPasswordRecoveryToken;
use App\Models\User;
use App\Services\StaffRecoveryService;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthRecovery01Test extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $employee;

    private User $customer;

    private User $merchant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::forceCreate([
            'name' => 'Site Owner',
            'username' => 'owner_ar01',
            'email' => 'owner@example.test',
            'email_verified_at' => now(),
            'password' => bcrypt('OwnerStrongPass123!'),
            'account_type' => 'owner',
            'active' => true,
        ]);

        $this->employee = User::forceCreate([
            'name' => 'Sales Rep',
            'username' => 'sales_ar01',
            'email' => 'sales@example.test',
            'email_verified_at' => now(),
            'password' => bcrypt('SalesStrongPass123!'),
            'account_type' => 'employee',
            'active' => true,
            'permissions' => ['orders.view'],
        ]);

        $this->customer = User::forceCreate([
            'name' => 'Customer One',
            'username' => 'cust_ar01',
            'email' => 'customer@example.test',
            'email_verified_at' => now(),
            'password' => bcrypt('CustStrongPass123!'),
            'account_type' => 'customer',
            'active' => true,
        ]);

        $this->merchant = User::forceCreate([
            'name' => 'Merchant One',
            'username' => 'merch_ar01',
            'email' => 'merchant@example.test',
            'email_verified_at' => now(),
            'password' => bcrypt('MerchStrongPass123!'),
            'account_type' => 'merchant',
            'merchant_status' => 'approved',
            'active' => true,
        ]);
    }

    public function test_staff_portal_loads_securely_in_three_locales_and_is_hidden_from_seo(): void
    {
        foreach (['ar' => 'rtl', 'en' => 'ltr', 'he' => 'rtl'] as $locale => $dir) {
            $res = $this->withSession(['locale' => $locale])->get('/a')->assertOk();
            $res->assertHeader('Referrer-Policy', 'no-referrer');
            $res->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
            $this->assertStringContainsString("dir=\"{$dir}\"", $res->getContent());
            $this->assertStringNotContainsString('staff_auth.', $res->getContent());
        }

        $robots = $this->get('/robots.txt')->assertOk()->getContent();
        $this->assertStringContainsString('Disallow: /a', $robots);

        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringNotContainsString('/a<', $sitemap);
    }

    public function test_staff_login_redirects_correctly_and_blocks_customers_and_merchants(): void
    {
        $this->post('/a', ['username' => $this->owner->username, 'password' => 'OwnerStrongPass123!'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($this->owner);

        $this->post('/logout');

        $this->post('/a', ['username' => $this->employee->username, 'password' => 'SalesStrongPass123!'])
            ->assertRedirect(route('admin.orders.index'));
        $this->assertAuthenticatedAs($this->employee);

        $this->post('/logout');

        // Customer blocked from /a
        $this->post('/a', ['username' => $this->customer->email, 'password' => 'CustStrongPass123!'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();

        // Merchant blocked from /a
        $this->post('/a', ['username' => $this->merchant->email, 'password' => 'MerchStrongPass123!'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_admin_self_recovery_respects_feature_flag_enumeration_and_role_isolation(): void
    {
        Mail::fake();

        // Disabled by default before SMTP activation
        config(['auth.staff_recovery.email_recovery_enabled' => false]);
        $this->post('/a/forgot-password', ['email' => $this->owner->email])->assertSessionHas('notice');
        Mail::assertNothingSent();

        // Enabled
        config(['auth.staff_recovery.email_recovery_enabled' => true]);

        // Sales employee, customer, merchant, unknown email → NO email sent
        foreach ([$this->employee->email, $this->customer->email, $this->merchant->email, 'missing@example.test'] as $email) {
            $this->post('/a/forgot-password', ['email' => $email])->assertSessionHas('notice');
        }
        Mail::assertNothingSent();

        // Unverified owner email → NO email sent (advance past per-minute throttle window)
        $this->travel(2)->minutes();
        $this->owner->forceFill(['email_verified_at' => null])->save();
        $this->post('/a/forgot-password', ['email' => $this->owner->email])->assertSessionHas('notice');
        Mail::assertNothingSent();

        // Verified active owner → email sent once
        $this->travel(65)->minutes();
        $this->owner->forceFill(['email_verified_at' => now()])->save();
        $this->post('/a/forgot-password', ['email' => $this->owner->email])->assertSessionHas('notice');
        Mail::assertSent(StaffPasswordResetMail::class, 1);

        $resetUrl = '';
        Mail::assertSent(StaffPasswordResetMail::class, function (StaffPasswordResetMail $mail) use (&$resetUrl) {
            $resetUrl = $mail->resetUrl;

            return true;
        });

        $token = basename((string) parse_url($resetUrl, PHP_URL_PATH));
        $oldSessionVersion = $this->owner->session_version;

        // Exchange token & reset password
        $this->get("/a/reset-password/{$token}")->assertRedirect(route('staff.password.reset.form'));
        $this->post('/a/reset-password', [
            'password' => 'NewOwnerStrongPass456!',
            'password_confirmation' => 'NewOwnerStrongPass456!',
        ])->assertRedirect(route('staff.login'));

        $this->owner->refresh();
        $this->assertTrue(Hash::check('NewOwnerStrongPass456!', $this->owner->password));
        $this->assertGreaterThan($oldSessionVersion, $this->owner->session_version);

        // Replay attack rejected
        $this->get("/a/reset-password/{$token}")->assertRedirect(route('staff.password.reset.form'));
        $this->get('/a/reset-password')->assertOk()->assertSee(__('staff_auth.reset.invalid'));
    }

    public function test_token_revocation_on_reissue_and_expiry(): void
    {
        Mail::fake();
        config(['auth.staff_recovery.email_recovery_enabled' => true]);

        $service = app(StaffRecoveryService::class);
        $service->requestAdminSelfRecovery($this->owner->email, 'ar');
        $first = StaffPasswordRecoveryToken::latest('id')->firstOrFail();

        $service->requestAdminSelfRecovery($this->owner->email, 'ar');
        $this->assertNotNull($first->fresh()->revoked_at);

        $second = StaffPasswordRecoveryToken::latest('id')->firstOrFail();
        $this->assertTrue($second->isUsable());

        // Expire second token (>15 minutes)
        $this->travel(16)->minutes();
        $this->assertFalse($second->fresh()->isUsable());
    }

    public function test_admin_can_issue_employee_temp_password_and_force_change_before_dashboard(): void
    {
        // Employee cannot issue temp password or reset link
        $this->actingAs($this->employee)
            ->post(route('admin.employees.temp_password', $this->employee), ['staff_password' => 'SalesStrongPass123!'])
            ->assertForbidden();

        // Owner sets temporary password
        $res = $this->actingAs($this->owner)
            ->post(route('admin.employees.temp_password', $this->employee), ['staff_password' => 'OwnerStrongPass123!'])
            ->assertRedirect(route('admin.employees.show', $this->employee));

        $tempPassword = session('staff_one_time_temp_password');
        $this->assertNotEmpty($tempPassword);
        $this->assertTrue($this->employee->fresh()->must_change_password);

        // Employee logs in via /a → forced to /a/change-password
        $this->post('/logout');
        $this->post('/a', ['username' => $this->employee->username, 'password' => $tempPassword])
            ->assertRedirect(route('staff.password.change'));

        // Middleware blocks /admin/orders until changed
        $this->get(route('admin.orders.index'))->assertRedirect(route('staff.password.change'));

        // Change password successfully
        $this->post(route('staff.password.change.store'), [
            'current_password' => $tempPassword,
            'password' => 'BrandNewSalesPass789!',
            'password_confirmation' => 'BrandNewSalesPass789!',
        ])->assertRedirect(route('admin.orders.index'));

        $this->assertFalse($this->employee->fresh()->must_change_password);
    }

    public function test_totp_2fa_challenge_recovery_code_single_use_and_preserved_on_reset(): void
    {
        $secret = Totp::generateSecret();
        $codes = Totp::generateRecoveryCodes(4);

        $this->owner->forceFill([
            'totp_secret' => $secret,
            'totp_enabled_at' => now(),
            'totp_recovery_codes' => $codes['hashed'],
        ])->save();

        // Login stops at /a/2fa challenge (guest until verified!)
        $this->post('/a', ['username' => $this->owner->username, 'password' => 'OwnerStrongPass123!'])
            ->assertRedirect(route('staff.totp.challenge'));
        $this->assertGuest();

        // Invalid code fails
        $this->post('/a/2fa', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        // Single-use recovery code succeeds
        $this->post('/a/2fa', ['code' => $codes['plain'][0]])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($this->owner);

        // Reuse of the same recovery code fails
        $this->post('/logout');
        $this->post('/a', ['username' => $this->owner->username, 'password' => 'OwnerStrongPass123!'])
            ->assertRedirect(route('staff.totp.challenge'));
        $this->post('/a/2fa', ['code' => $codes['plain'][0]])->assertSessionHasErrors('code');
        $this->assertGuest();

        // Valid TOTP code succeeds
        $this->post('/a/2fa', ['code' => Totp::codeFor($secret)])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($this->owner);

        // Emergency CLI password recovery preserves 2FA
        $this->artisan('admin:recover-password', ['--email' => $this->owner->email])
            ->expectsConfirmation('Confirm emergency password rotation? All active sessions will be invalidated (2FA is preserved).', 'yes')
            ->expectsQuestion('Enter new password (min 12 chars)', 'CliRecoveredPass999!')
            ->expectsQuestion('Confirm new password', 'CliRecoveredPass999!')
            ->assertSuccessful();

        $this->owner->refresh();
        $this->assertTrue(Hash::check('CliRecoveredPass999!', $this->owner->password));
        $this->assertTrue($this->owner->hasTotpEnabled());
    }
}
