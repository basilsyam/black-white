<?php

namespace Tests\Feature;

use App\Events\MerchantApplicationSubmitted;
use App\Models\AccountAudit;
use App\Models\User;
use App\Services\Accounts;
use App\Support\Permissions;
use App\Support\PricingAudience;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AccountsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Strong-test-pass-91';

    public function test_signup_normalizes_input_and_ignores_privilege_fields(): void
    {
        Event::fake([MerchantApplicationSubmitted::class]);
        $this->assertSame('retail', app(PricingAudience::class)->resolve(null));
        $this->get(route('merchant.status'))->assertRedirect(route('login'));
        $form = $this->registration(' MiXeD-Name ');
        $this->postJson(route('merchant.register.store'), [
            ...$form, 'account_type' => 'owner', 'merchant_status' => 'approved',
            'permissions' => ['backups.restore'], 'active' => false, 'decision_by' => 757,
        ])->assertCreated();
        $user = User::where('username', 'mixed-name')->sole();
        $this->assertSame('merchant', $user->account_type);
        $this->assertSame('pending', $user->merchant_status);
        $this->assertTrue($user->active);
        $this->assertNull($user->email);
        $this->assertNull($user->permissions);
        $this->assertNull($user->decision_by);
        $this->assertSame('+442071234567', $user->phone);
        $this->assertNotSame(self::PASSWORD, $user->password);
        Event::assertDispatched(MerchantApplicationSubmitted::class, fn ($event) => $event->merchantId === $user->id);

        $this->postJson(route('merchant.register.store'), $this->registration('MIXED-name'))
            ->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->withSession(['locale' => 'he'])->postJson(route('merchant.register.store'), [
            ...$this->registration('valid-name'), 'phone' => '0591234567', 'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors(['phone', 'password'])->assertJsonFragment([
            'phone' => ['הזינו מספר טלפון עם + וקידומת המדינה.'],
        ]);
        $this->assertSame(1, User::where('account_type', 'merchant')->count());
    }

    public function test_merchant_approval_activation_and_rejection_are_independent(): void
    {
        $owner = $this->account('owner');
        $merchant = $this->account('merchant');
        $rejected = $this->account('merchant');
        $audience = app(PricingAudience::class);
        $this->assertSame('retail', $audience->resolve($merchant));
        $this->assertSame('retail', $audience->resolve($owner));

        $this->actingAs($owner)->postJson(route('admin.merchants.decision', $merchant), [
            'decision' => 'approved', 'decision_by' => 999,
        ])->assertNoContent();
        $this->assertSame($owner->id, $merchant->fresh()->decision_by);
        $this->assertNotNull($merchant->fresh()->decision_at);
        $this->assertSame('wholesale', $audience->resolve($merchant->fresh()));
        $this->postJson(route('admin.merchants.decision', $merchant), ['decision' => 'rejected'])->assertConflict();
        $this->assertSame(1, AccountAudit::where('target_id', $merchant->id)->where('action', 'merchant.decided')->count());

        $this->patchJson(route('admin.merchants.activation', $merchant), ['active' => false])->assertNoContent();
        $this->assertSame('retail', $audience->resolve($merchant->fresh()));
        $this->patchJson(route('admin.merchants.activation', $merchant), ['active' => true])->assertNoContent();
        $this->assertSame('wholesale', $audience->resolve($merchant->fresh()));

        $this->postJson(route('admin.merchants.decision', $rejected), ['decision' => 'rejected'])->assertNoContent();
        $this->patchJson(route('admin.merchants.activation', $rejected), ['active' => false])->assertNoContent();
        $this->patchJson(route('admin.merchants.activation', $rejected), ['active' => true])->assertNoContent();
        $this->assertSame('retail', $audience->resolve($rejected->fresh()));
    }

    public function test_revocation_takes_effect_for_database_and_other_sessions_and_remember_token(): void
    {
        config(['session.driver' => 'database']);
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $merchant = $this->account('merchant');
        $merchant->forceFill(['merchant_status' => 'approved', 'remember_token' => str_repeat('z', 60)])->save();
        $owner = $this->account('owner');
        $guard = Auth::guard();
        $key = $guard->getName();
        $rememberName = $guard->getRecallerName();
        $remember = implode('|', [$merchant->id, $merchant->remember_token, $merchant->password]);
        foreach (['a', 'b'] as $letter) {
            DB::table('sessions')->insert([
                'id' => str_repeat($letter, 40), 'user_id' => $merchant->id, 'last_activity' => time(),
                'payload' => base64_encode(serialize([$key => $merchant->id, 'account_session_version' => 0])),
            ]);
        }
        $this->actingAs($owner)->patchJson(route('admin.merchants.activation', $merchant), ['active' => false])->assertNoContent();
        $this->assertDatabaseMissing('sessions', ['user_id' => $merchant->id]);
        $this->assertNull($merchant->fresh()->remember_token);
        $this->patchJson(route('admin.merchants.activation', $merchant), ['active' => true])->assertNoContent();

        Auth::forgetGuards();
        // Simulate a session written after revocation by an already-running request.
        DB::table('sessions')->insert([
            'id' => str_repeat('c', 40), 'user_id' => $merchant->id, 'last_activity' => time(),
            'payload' => base64_encode(serialize([$key => $merchant->id, 'account_session_version' => 0])),
        ]);
        $this->withCookie(config('session.cookie'), str_repeat('c', 40))
            ->getJson(route('merchant.status'))->assertUnauthorized();
        Auth::forgetGuards();
        $this->withCookie(config('session.cookie'), str_repeat('b', 40))->withCookie($rememberName, $remember)
            ->getJson(route('merchant.status'))->assertUnauthorized();
    }

    public function test_order_contract_and_owner_control_hold_on_direct_requests(): void
    {
        $owner = $this->account('owner');
        $plain = $this->account('employee');
        $delegated = $this->account('employee', array_values(array_filter(Permissions::keys(), fn ($key) => $key !== Permissions::INCLUDED)));
        $this->assertTrue(Gate::forUser($plain)->allows('orders.view'));
        $this->assertTrue(Gate::forUser($delegated)->allows('orders.view'));
        $this->assertFalse(Gate::forUser($plain)->allows('orders.edit_customer'));
        $this->assertTrue(Gate::forUser($delegated)->allows('orders.edit_customer'));
        $this->assertTrue(Gate::forUser($delegated)->allows('refunds.execute'));
        $this->assertFalse(Gate::forUser($owner)->allows('unknown.permission'));

        $this->actingAs($plain)->getJson(route('admin.audit.index'))->assertForbidden();
        $this->getJson(route('admin.employees.index'))->assertForbidden();
        $this->patchJson(route('admin.employees.update', $delegated), $this->registration('wrong-target'))->assertForbidden();
        $this->actingAs($delegated)->patchJson(route('admin.employees.activation', $owner), ['active' => false])->assertForbidden();
        $this->patchJson(route('admin.employees.update', $owner), $this->registration('owner-takeover'))->assertForbidden();
        $this->patchJson(route('admin.employees.permissions', $delegated), ['permission_version' => 0])->assertForbidden();
        $this->patchJson(route('admin.employees.permissions', $plain), [
            'permission_version' => 0, 'permissions' => ['backups.view'],
        ])->assertForbidden();
        $this->postJson(route('admin.employees.store'), [
            ...$this->registration('new-employee'), 'account_type' => 'owner', 'permissions' => ['backups.restore'],
        ])->assertNoContent();
        $created = User::where('username', 'new-employee')->sole();
        $this->assertSame('employee', $created->account_type);
        $this->assertNull($created->permissions);

        $this->actingAs($owner)->patchJson(route('admin.employees.permissions', $delegated), [
            'permission_version' => 0, 'permissions' => [],
        ])->assertNoContent();
        $this->assertFalse(Gate::forUser($delegated->fresh())->allows('orders.edit_customer'));
        $this->assertTrue(Gate::forUser($delegated->fresh())->allows('orders.view'));
        Auth::forgetGuards();
        $this->actingAs($delegated->fresh())->getJson(route('admin.audit.index'))->assertForbidden();
        $this->assertTrue($owner->fresh()->active);
    }

    public function test_grant_round_trip_conflicts_and_audit_redaction(): void
    {
        $owner = $this->account('owner');
        $employee = $this->account('employee');
        $route = route('admin.employees.permissions', $employee);
        $this->actingAs($owner)->get(route('admin.employees.show', $employee))->assertOk();

        $all = array_values(array_filter(Permissions::keys(), fn ($key) => $key !== Permissions::INCLUDED && ! Permissions::protected($key)));
        $this->patchJson($route, ['permission_version' => 0, 'permissions' => $all])->assertNoContent();
        $this->assertEqualsCanonicalizing($all, $employee->fresh()->permissions);
        $this->patchJson($route, ['permission_version' => 0, 'permissions' => []])->assertConflict();
        $this->patchJson($route, ['permission_version' => 1, 'permissions' => ['backups.restore']])->assertUnprocessable();
        $this->patchJson($route, ['permission_version' => 1, 'permissions' => ['something.fake']])->assertUnprocessable();
        $this->patchJson($route, ['permission_version' => 1, 'permissions' => ['orders.view']])->assertUnprocessable();
        $this->patchJson($route, ['permission_version' => 1, 'permissions' => ['orders.edit_customer', 'backups.view', 'backups.restore']])->assertNoContent();
        $this->assertTrue($employee->fresh()->can('backups.restore'));
        $this->patchJson($route, ['permission_version' => 2])->assertNoContent();
        $this->assertSame([], $employee->fresh()->permissions);
        $this->assertTrue($employee->fresh()->can('orders.view'));

        $changes = AccountAudit::where('target_id', $employee->id)->where('action', 'employee.permissions')->latest('id')->firstOrFail()->changes;
        $this->assertContains('backups.restore', $changes['removed']);
        $this->assertSame([], $changes['permissions']['after']);
        $this->patchJson(route('admin.employees.update', $employee), $this->registration($employee->username))->assertNoContent();
        $this->get(route('admin.audit.index'))->assertOk()->assertDontSee(self::PASSWORD)->assertDontSee($employee->fresh()->password);
        $this->assertStringNotContainsString(self::PASSWORD, AccountAudit::all()->toJson());
    }

    public function test_login_rotates_session_logout_is_post_and_attempts_are_throttled(): void
    {
        $merchant = $this->account('merchant');
        $merchant->forceFill(['merchant_status' => 'approved'])->save();
        $this->get(route('login'))->assertOk();
        $initial = session()->getId();
        $this->postJson(route('login.store'), [
            'username' => strtoupper($merchant->username), 'password' => self::PASSWORD,
        ])->assertNoContent();
        $this->assertAuthenticatedAs($merchant);
        $this->assertNotSame($initial, session()->getId());
        $this->assertSame('wholesale', app(PricingAudience::class)->resolve(Auth::user()));
        $this->get(route('merchant.status'))->assertOk();
        $this->get(route('logout'))->assertMethodNotAllowed();
        $this->postJson(route('logout'))->assertNoContent();
        $this->assertGuest();
        $this->assertSame('retail', app(PricingAudience::class)->resolve(Auth::user()));

        $merchant->forceFill(['active' => false])->save();
        $this->withSession(['locale' => 'ar'])->postJson(route('login.store'), [
            'username' => $merchant->username, 'password' => self::PASSWORD,
        ])->assertUnprocessable()->assertJsonFragment(['username' => ['بيانات الدخول غير صحيحة.']]);
        $this->assertGuest();

        $bad = ['username' => 'unknown-person', 'password' => self::PASSWORD];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson(route('login.store'), $bad)->assertUnprocessable();
        }
        $this->postJson(route('login.store'), $bad)->assertTooManyRequests();
    }

    public function test_database_prevents_second_owner_and_legacy_email_can_sign_in(): void
    {
        $owner = $this->account('owner');
        $this->artisan('accounts:create-owner')->assertExitCode(1);
        $legacy = User::create(['name' => 'Legacy', 'email' => 'legacy@example.test', 'password' => self::PASSWORD]);
        $this->postJson(route('login.store'), ['username' => $legacy->email, 'password' => self::PASSWORD])->assertNoContent();
        $this->assertSame('retail', app(PricingAudience::class)->resolve(Auth::user()));
        $this->assertFalse($legacy->fresh()->can('orders.view'));

        $this->expectException(UniqueConstraintViolationException::class);
        User::whereKey($legacy->id)->update(['account_type' => $owner->account_type]);
    }

    private function account(string $type, array $permissions = []): User
    {
        $user = app(Accounts::class)->create($this->registration('user-'.strtolower(str()->random(12))), $type === 'employee' ? 'merchant' : $type);
        if ($type === 'employee') {
            $user->forceFill(['account_type' => 'employee', 'merchant_status' => null, 'phone' => null, 'permissions' => $permissions])->save();
        }

        return $user->fresh();
    }

    private function registration(string $username): array
    {
        return [
            'name' => 'Test account', 'username' => $username, 'phone' => '+44 (20) 7123-4567',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ];
    }
}
