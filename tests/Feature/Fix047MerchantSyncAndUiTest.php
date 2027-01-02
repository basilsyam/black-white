<?php

namespace Tests\Feature;

use App\Models\MerchantApplication;
use App\Models\User;
use App\Services\Accounts;
use App\Services\CustomerAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Fix047MerchantSyncAndUiTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Strong-Merchant-Pass-2026!';

    public function test_merchant_queue_partial_json_returns_html_and_counts(): void
    {
        $owner = $this->createOwner();
        $c1 = $this->createCustomer('m1@example.test', '+970591000011');
        $c2 = $this->createCustomer('m2@example.test', '+970591000012');

        $app1 = $this->submitApplication($c1, 'Alpha Perfumes');
        $app2 = $this->submitApplication($c2, 'Beta Oud');

        $this->actingAs($owner)->postJson(route('admin.merchant-applications.decide', $app1), [
            'decision' => 'approved',
            'version' => $app1->version,
            'staff_password' => self::PASSWORD,
        ])->assertOk();

        $res = $this->actingAs($owner)
            ->withHeader('X-BW-Partial', '1')
            ->getJson(route('admin.merchant-applications.index', ['status' => 'pending']))
            ->assertOk()
            ->assertJsonStructure(['html', 'counts'])
            ->assertJsonPath('counts.all', 2)
            ->assertJsonPath('counts.pending', 1)
            ->assertJsonPath('counts.approved', 1)
            ->assertJsonPath('counts.rejected', 0)
            ->assertJsonPath('counts.suspended', 0);

        $this->assertStringContainsString('Beta Oud', $res->json('html'));
        $this->assertStringNotContainsString('Alpha Perfumes', $res->json('html'));
        $this->assertSame('pending', $app2->fresh()->status);
    }

    public function test_reject_suspend_and_reactivate_return_live_counts_and_updated_detail_html(): void
    {
        $owner = $this->createOwner();
        $c1 = $this->createCustomer('r1@example.test', '+970591000021');
        $c2 = $this->createCustomer('r2@example.test', '+970591000022');

        $app1 = $this->submitApplication($c1, 'One House');
        $app2 = $this->submitApplication($c2, 'Two House');

        // Approve app1
        $this->actingAs($owner)->postJson(route('admin.merchant-applications.decide', $app1), [
            'decision' => 'approved',
            'version' => $app1->version,
            'staff_password' => self::PASSWORD,
        ])
            ->assertOk()
            ->assertJsonPath('counts.all', 2)
            ->assertJsonPath('counts.pending', 1)
            ->assertJsonPath('counts.approved', 1)
            ->assertJsonPath('counts.rejected', 0)
            ->assertJsonPath('counts.suspended', 0);

        // Reject app2 -> matches exact FIX-047 table: all=2, pending=0, approved=1, rejected=1, suspended=0
        $rejectRes = $this->actingAs($owner)->postJson(route('admin.merchant-applications.decide', $app2), [
            'decision' => 'rejected',
            'reason' => 'Missing store address',
            'version' => $app2->version,
            'staff_password' => self::PASSWORD,
        ])
            ->assertOk()
            ->assertJsonPath('status', 'rejected')
            ->assertJsonPath('counts.all', 2)
            ->assertJsonPath('counts.pending', 0)
            ->assertJsonPath('counts.approved', 1)
            ->assertJsonPath('counts.rejected', 1)
            ->assertJsonPath('counts.suspended', 0);

        $this->assertStringContainsString('is-rejected', $rejectRes->json('html'));
        $this->assertStringContainsString('f16-timeline', $rejectRes->json('html'));

        // Suspend app1
        $suspendRes = $this->actingAs($owner)->postJson(route('admin.merchants.suspend_entitlement', $c1), [
            'reason' => 'Policy review',
            'staff_password' => self::PASSWORD,
        ])
            ->assertOk()
            ->assertJsonPath('counts.all', 2)
            ->assertJsonPath('counts.pending', 0)
            ->assertJsonPath('counts.approved', 0)
            ->assertJsonPath('counts.rejected', 1)
            ->assertJsonPath('counts.suspended', 1);

        $this->assertStringContainsString('is-suspended', $suspendRes->json('html'));

        // Reactivate app1
        $reactivateRes = $this->actingAs($owner)->postJson(route('admin.merchants.reactivate_entitlement', $c1), [
            'reason' => 'Review completed',
            'staff_password' => self::PASSWORD,
        ])
            ->assertOk()
            ->assertJsonPath('counts.all', 2)
            ->assertJsonPath('counts.pending', 0)
            ->assertJsonPath('counts.approved', 1)
            ->assertJsonPath('counts.rejected', 1)
            ->assertJsonPath('counts.suspended', 0);

        $this->assertStringContainsString('is-active', $reactivateRes->json('html'));
    }

    public function test_remember_me_labels_are_updated_across_all_locales(): void
    {
        $this->assertSame('إبقائي مسجل الدخول', trans('f15.login.remember', [], 'ar'));
        $this->assertSame('Keep me signed in', trans('f15.login.remember', [], 'en'));
        $this->assertSame('השאר אותי מחובר', trans('f15.login.remember', [], 'he'));
    }

    public function test_fix047a_rejection_validation_modal_customer_card_and_resubmission_history(): void
    {
        $owner = $this->createOwner();
        $customer = $this->createCustomer('reapply@example.test', '+970591000033');
        $app = $this->submitApplication($customer, 'Original Perfume House');

        // Whitespace-only reason fails
        $this->actingAs($owner)->postJson(route('admin.merchant-applications.decide', $app), [
            'decision' => 'rejected',
            'reason' => '     ',
            'version' => $app->version,
            'staff_password' => self::PASSWORD,
        ])->assertUnprocessable()->assertJsonValidationErrors('reason');

        // Wrong staff password fails
        $this->actingAs($owner)->postJson(route('admin.merchant-applications.decide', $app), [
            'decision' => 'rejected',
            'reason' => 'Business license is missing',
            'version' => $app->version,
            'staff_password' => 'wrong-password-123',
        ])->assertUnprocessable()->assertJsonValidationErrors('staff_password');

        // Still pending after failed attempts
        $this->assertSame('pending', $app->fresh()->status);

        // Valid rejection succeeds with real reason and live counts
        $this->actingAs($owner)->postJson(route('admin.merchant-applications.decide', $app), [
            'decision' => 'rejected',
            'reason' => '  Business license is missing  ',
            'version' => $app->version,
            'staff_password' => self::PASSWORD,
        ])
            ->assertOk()
            ->assertJsonPath('status', 'rejected')
            ->assertJsonPath('counts.pending', 0)
            ->assertJsonPath('counts.rejected', 1);

        $rejectedApp = $app->fresh();
        $this->assertSame('Business license is missing', $rejectedApp->rejection_reason);
        $this->assertSame($owner->id, $rejectedApp->decision_by);
        $this->assertNotNull($rejectedApp->decision_at);

        // Customer sees real reason, reference, edit & reapply CTA, and hidden form initially
        $customerPage = $this->actingAs($customer->fresh())->get(route('merchant.apply'))->assertOk();
        $customerPage->assertSee($rejectedApp->reference);
        $customerPage->assertSee('Business license is missing');
        $this->assertMatchesRegularExpression('/id="f17-reapply-section"\s+hidden/', $customerPage->getContent());
        $customerPage->assertSee('data-f17-toggle-reapply', false);

        // Admin queue renders the unified action confirmation modal
        $this->actingAs($owner)->get(route('admin.merchant-applications.index'))
            ->assertOk()
            ->assertSee('data-f16-action-modal', false)
            ->assertSee('data-f16-action-reason', false)
            ->assertSee('bw-close-clean', false);

        // Resubmit creates a new pending application while preserving previous rejected row
        $this->actingAs($customer->fresh())->postJson(route('merchant.apply.store'), [
            'business_name' => 'Updated Perfume House',
            'responsible_name' => 'QA Manager',
            'country_calling_code' => '+970',
            'phone_region' => 'PS',
            'phone' => '0591234567',
            'email' => $customer->email,
            'country' => 'Palestine',
            'city' => 'Nablus',
            'business_address' => 'Rafidia Street, Building 22',
        ])->assertCreated()->assertJsonPath('status', 'pending');

        // Pending detail pane exposes action modal buttons and zero inline password inputs
        $newPending = MerchantApplication::where('user_id', $customer->id)->where('status', 'pending')->sole();
        $pendingDetail = $this->actingAs($owner)->getJson(route('admin.merchant-applications.show', $newPending))->assertOk();
        $this->assertStringNotContainsString('type="password"', $pendingDetail->json('html'));
        $this->assertStringContainsString('data-f16-open-action-modal', $pendingDetail->json('html'));

        // Duplicate concurrent submission is blocked (409)
        $this->actingAs($customer->fresh())->postJson(route('merchant.apply.store'), [
            'business_name' => 'Duplicate Perfume House',
            'responsible_name' => 'QA Manager',
            'country_calling_code' => '+970',
            'phone_region' => 'PS',
            'phone' => '0591234567',
            'email' => $customer->email,
            'country' => 'Palestine',
            'city' => 'Nablus',
            'business_address' => 'Rafidia Street, Building 22',
        ])->assertConflict();

        // History preserved & customer still retail until approved
        $this->assertSame(2, MerchantApplication::where('user_id', $customer->id)->count());
        $this->assertSame('Business license is missing', $app->fresh()->rejection_reason);
        $this->assertSame('pending', $customer->fresh()->merchant_status);
        $this->assertFalse($customer->fresh()->isApprovedMerchant());
    }

    private function createOwner(): User
    {
        return app(Accounts::class)->create([
            'name' => 'Owner QA47',
            'username' => 'owner47-'.strtolower(str()->random(6)),
            'phone' => '+970591234567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ], 'owner');
    }

    private function createCustomer(string $email, string $phone): User
    {
        return app(CustomerAccountService::class)->register([
            'name' => 'Customer '.substr($email, 0, 5),
            'country_calling_code' => '+970',
            'phone_region' => 'PS',
            'phone' => $phone,
            'email' => $email,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'terms_accepted' => '1',
        ]);
    }

    private function submitApplication(User $customer, string $businessName): MerchantApplication
    {
        $this->actingAs($customer)->postJson(route('merchant.apply.store'), [
            'business_name' => $businessName,
            'responsible_name' => 'QA Manager',
            'country_calling_code' => '+970',
            'phone_region' => 'PS',
            'phone' => '0591234567',
            'email' => $customer->email,
            'country' => 'Palestine',
            'city' => 'Ramallah',
            'business_address' => 'Al-Irsal Street, Building 10',
        ])->assertCreated();

        return MerchantApplication::where('user_id', $customer->id)->latest('id')->firstOrFail();
    }
}
