<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\MemberContribution;
use App\Models\User;
use App\Services\BenefitAccrualService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Ledger behavior beyond the two basic role tests in MemberContributionTest.
 */
class MemberContributionLedgerTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function record(User $user, Member $member, array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)->post(route('members.contributions.store', $member), $overrides + [
            'amount' => 150,
            'contribution_tier' => 75,
            'contribution_date' => now()->toDateString(),
            'reference_no' => 'CON-'.uniqid(),
            'remarks' => 'Monthly contribution',
        ]);
    }

    // ---- Benefit period association ------------------------------------

    public function test_a_contribution_is_linked_to_the_benefit_period_covering_its_date(): void
    {
        $member = Member::factory()->create();
        $period = app(BenefitAccrualService::class)->accrue($member->load('dependents'), Carbon::now());

        $this->record($this->userWithRole(User::ROLE_FINANCE_STAFF), $member, [
            'contribution_date' => $period->from_date->toDateString(),
            'reference_no' => 'IN-PERIOD',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('member_contributions', [
            'member_id' => $member->id,
            'reference_no' => 'IN-PERIOD',
            'benefit_period_id' => $period->id,
        ]);
    }

    public function test_a_contribution_outside_any_period_is_saved_without_a_period(): void
    {
        $member = Member::factory()->create();
        app(BenefitAccrualService::class)->accrue($member->load('dependents'), Carbon::now());

        $this->record($this->userWithRole(User::ROLE_FINANCE_STAFF), $member, [
            'contribution_date' => now()->subYears(5)->toDateString(),
            'reference_no' => 'OLD',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('member_contributions', [
            'member_id' => $member->id,
            'reference_no' => 'OLD',
            'benefit_period_id' => null,
        ]);
    }

    public function test_a_linked_contribution_appears_on_the_benefit_period_receipt(): void
    {
        $member = Member::factory()->create();
        $period = app(BenefitAccrualService::class)->accrue($member->load('dependents'), Carbon::now());
        $finance = $this->userWithRole(User::ROLE_FINANCE_STAFF);

        $this->record($finance, $member, [
            'contribution_date' => $period->from_date->toDateString(),
            'amount' => 12345.67,
            'reference_no' => 'ON-RECEIPT-77',
        ]);

        $this->actingAs($finance)
            ->get(route('members.benefit-periods.receipt', [$member, $period]))
            ->assertOk()
            ->assertSee('12,345.67');
    }

    // ---- Tier (existing 75/100 rule is reused, not replaced) -----------

    public function test_the_tier_defaults_to_the_existing_calculation_when_left_automatic(): void
    {
        $member = Member::factory()->create();

        $this->record($this->userWithRole(User::ROLE_FINANCE_STAFF), $member, [
            'contribution_tier' => null,
            'reference_no' => 'AUTO-75',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('member_contributions', ['reference_no' => 'AUTO-75', 'contribution_tier' => 75]);
    }

    public function test_the_automatic_tier_is_100_when_the_member_has_a_dependent(): void
    {
        $member = Member::factory()->create();
        $member->dependents()->create(['name' => 'Test Spouse', 'relation' => 'Spouse']);

        $this->record($this->userWithRole(User::ROLE_FINANCE_STAFF), $member, [
            'contribution_tier' => null,
            'reference_no' => 'AUTO-100',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('member_contributions', ['reference_no' => 'AUTO-100', 'contribution_tier' => 100]);
    }

    public function test_an_explicit_tier_is_kept(): void
    {
        $member = Member::factory()->create();

        $this->record($this->userWithRole(User::ROLE_FINANCE_STAFF), $member, [
            'contribution_tier' => 100,
            'reference_no' => 'EXPLICIT',
        ]);

        $this->assertDatabaseHas('member_contributions', ['reference_no' => 'EXPLICIT', 'contribution_tier' => 100]);
    }

    // ---- Validation ----------------------------------------------------

    public function test_a_duplicate_reference_for_the_same_member_is_a_validation_error_not_a_crash(): void
    {
        $member = Member::factory()->create();
        $finance = $this->userWithRole(User::ROLE_FINANCE_STAFF);

        $this->record($finance, $member, ['reference_no' => 'DUP-1'])->assertSessionHasNoErrors();
        $this->record($finance, $member, ['reference_no' => 'DUP-1'])->assertSessionHasErrors('reference_no');

        $this->assertSame(1, MemberContribution::where('reference_no', 'DUP-1')->count());
    }

    public function test_the_same_reference_is_allowed_for_a_different_member(): void
    {
        $finance = $this->userWithRole(User::ROLE_FINANCE_STAFF);

        $this->record($finance, Member::factory()->create(), ['reference_no' => 'SHARED'])->assertSessionHasNoErrors();
        $this->record($finance, Member::factory()->create(), ['reference_no' => 'SHARED'])->assertSessionHasNoErrors();

        $this->assertSame(2, MemberContribution::where('reference_no', 'SHARED')->count());
    }

    public function test_contributions_without_a_reference_can_be_recorded_repeatedly(): void
    {
        $member = Member::factory()->create();
        $finance = $this->userWithRole(User::ROLE_FINANCE_STAFF);

        $this->record($finance, $member, ['reference_no' => null])->assertSessionHasNoErrors();
        $this->record($finance, $member, ['reference_no' => null])->assertSessionHasNoErrors();

        $this->assertSame(2, MemberContribution::where('member_id', $member->id)->count());
    }

    public function test_invalid_contribution_input_is_rejected(): void
    {
        $member = Member::factory()->create();
        $finance = $this->userWithRole(User::ROLE_FINANCE_STAFF);

        $this->record($finance, $member, ['amount' => 0])->assertSessionHasErrors('amount');
        $this->record($finance, $member, ['amount' => -10])->assertSessionHasErrors('amount');
        $this->record($finance, $member, ['amount' => 'abc'])->assertSessionHasErrors('amount');
        $this->record($finance, $member, ['contribution_tier' => 80])->assertSessionHasErrors('contribution_tier');
        $this->record($finance, $member, ['contribution_date' => 'not-a-date'])->assertSessionHasErrors('contribution_date');
        $this->record($finance, $member, ['contribution_date' => now()->addDays(3)->toDateString()])->assertSessionHasErrors('contribution_date');

        $this->actingAs($finance)
            ->post(route('members.contributions.store', $member), [])
            ->assertSessionHasErrors(['amount', 'contribution_date']);

        $this->assertSame(0, MemberContribution::count());
    }

    // ---- Authorization -------------------------------------------------

    public function test_administrator_can_record_a_contribution(): void
    {
        $member = Member::factory()->create();

        $this->record($this->userWithRole(User::ROLE_ADMINISTRATOR), $member, ['reference_no' => 'ADMIN-1'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('member_contributions', ['reference_no' => 'ADMIN-1']);
    }

    public function test_other_roles_cannot_record_a_contribution(): void
    {
        foreach ([User::ROLE_CLAIMS_STAFF, User::ROLE_RECORDS_STAFF, User::ROLE_VIEWER_MANAGEMENT] as $role) {
            $this->record($this->userWithRole($role), Member::factory()->create())->assertForbidden();
        }

        $this->assertSame(0, MemberContribution::count());
    }

    public function test_the_ledger_is_append_only_there_are_no_edit_or_delete_routes(): void
    {
        foreach (['update', 'destroy', 'edit', 'delete'] as $action) {
            $this->assertFalse(Route::has("members.contributions.{$action}"), "members.contributions.{$action} exists");
        }
    }

    public function test_the_recorder_is_stored_and_the_entry_is_audit_logged(): void
    {
        $finance = $this->userWithRole(User::ROLE_FINANCE_STAFF);
        $member = Member::factory()->create();

        $this->record($finance, $member, ['reference_no' => 'AUDIT-1']);

        $this->assertDatabaseHas('member_contributions', ['reference_no' => 'AUDIT-1', 'recorded_by' => $finance->id]);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'contribution',
            'subject_type' => MemberContribution::class,
            'causer_id' => $finance->id,
        ]);
    }

    // ---- UI ------------------------------------------------------------

    public function test_the_member_page_lists_contribution_history_for_all_viewing_roles(): void
    {
        $member = Member::factory()->create();
        $this->record($this->userWithRole(User::ROLE_FINANCE_STAFF), $member, ['reference_no' => 'HISTORY-9']);

        foreach ([User::ROLE_ADMINISTRATOR, User::ROLE_CLAIMS_STAFF, User::ROLE_FINANCE_STAFF, User::ROLE_RECORDS_STAFF] as $role) {
            $this->actingAs($this->userWithRole($role))
                ->get(route('members.show', $member))
                ->assertOk()
                ->assertSee('Contributions')
                ->assertSee('HISTORY-9');
        }
    }

    public function test_only_finance_roles_see_the_record_contribution_button(): void
    {
        $member = Member::factory()->create();

        $this->actingAs($this->userWithRole(User::ROLE_FINANCE_STAFF))
            ->get(route('members.show', $member))
            ->assertSee('+ Record contribution');

        $this->actingAs($this->userWithRole(User::ROLE_CLAIMS_STAFF))
            ->get(route('members.show', $member))
            ->assertOk()
            ->assertDontSee('+ Record contribution');
    }

    public function test_an_empty_ledger_shows_an_empty_state(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_CLAIMS_STAFF))
            ->get(route('members.show', Member::factory()->create()))
            ->assertOk()
            ->assertSee('No contributions recorded.');
    }

    // ---- Existing calculation is untouched -----------------------------

    public function test_recording_a_contribution_does_not_change_benefit_calculations(): void
    {
        $member = Member::factory()->create();
        $service = app(BenefitAccrualService::class);

        $before = $service->calculate($member->fresh()->load('dependents'));
        $this->record($this->userWithRole(User::ROLE_FINANCE_STAFF), $member);
        $after = $service->calculate($member->fresh()->load('dependents'));

        $this->assertEquals($before['ghp_amount'], $after['ghp_amount']);
        $this->assertEquals($before['used'], $after['used']);
        $this->assertEquals($before['available'], $after['available']);
    }
}
