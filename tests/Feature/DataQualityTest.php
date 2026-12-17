<?php

namespace Tests\Feature;

use App\Models\BenefitPeriod;
use App\Models\Member;
use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DataQualityController and BenefitPeriodController::update had zero test
 * coverage before this — added as part of the audit pass on 2026-09-22
 * (see task.md). The legacy-orphan-counts section is only tested for its
 * null/unreachable state, since the 'legacy' Postgres connection is never
 * configured in this environment (see task.md § accrual engine trace).
 */
class DataQualityTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);
    }

    public function test_a_non_admin_cannot_view_the_data_quality_report(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_CLAIMS_STAFF, 'is_active' => true]);

        $this->actingAs($staff)->get(route('data-quality.index'))->assertForbidden();
    }

    public function test_shows_empty_states_when_nothing_is_flagged(): void
    {
        $response = $this->actingAs($this->admin())->get(route('data-quality.index'));

        $response->assertOk();
        $response->assertSee('None found.', false);
    }

    public function test_flags_a_benefit_period_with_an_incorrect_start_month_for_the_members_type(): void
    {
        $member = Member::factory()->create(['member_type' => Member::MEMBER_TYPE_EMPLOYEE]);

        // Employees should start Apr 1 — this one starts Jan 1 instead.
        $period = BenefitPeriod::factory()->for($member)->create([
            'from_date' => '2025-01-01',
            'to_date' => '2025-12-31',
            'member_type' => Member::MEMBER_TYPE_EMPLOYEE,
        ]);

        $response = $this->actingAs($this->admin())->get(route('data-quality.index'));

        $response->assertSee($member->code);
        $response->assertSee('1 flagged');
    }

    public function test_flags_a_benefit_period_with_an_implausible_year(): void
    {
        $member = Member::factory()->create(['member_type' => Member::MEMBER_TYPE_EMPLOYEE]);

        BenefitPeriod::factory()->for($member)->create([
            'from_date' => '1943-04-01',
            'to_date' => '1944-03-31',
            'member_type' => Member::MEMBER_TYPE_EMPLOYEE,
        ]);

        $response = $this->actingAs($this->admin())->get(route('data-quality.index'));

        $response->assertSee($member->code);
    }

    public function test_does_not_flag_a_correctly_dated_benefit_period(): void
    {
        $member = Member::factory()->create(['member_type' => Member::MEMBER_TYPE_AGENT]);

        BenefitPeriod::factory()->for($member)->create([
            'from_date' => '2025-06-01',
            'to_date' => '2026-05-31',
            'member_type' => Member::MEMBER_TYPE_AGENT,
        ]);

        $response = $this->actingAs($this->admin())->get(route('data-quality.index'));

        $response->assertDontSee($member->code);
    }

    public function test_flags_active_members_with_a_zero_ghp_amount(): void
    {
        $member = Member::factory()->create(['is_active' => true, 'ghp_amount' => 0]);

        $response = $this->actingAs($this->admin())->get(route('data-quality.index'));

        $response->assertSee($member->code);
    }

    public function test_does_not_flag_inactive_members_with_a_zero_ghp_amount(): void
    {
        $member = Member::factory()->create(['is_active' => false, 'ghp_amount' => 0]);

        $response = $this->actingAs($this->admin())->get(route('data-quality.index'));

        $response->assertDontSee($member->code);
    }

    public function test_flags_active_members_with_a_deduction_start_date_but_no_benefit_period(): void
    {
        $member = Member::factory()->create([
            'is_active' => true,
            'deduction_start_date' => '2025-04-01',
        ]);

        $response = $this->actingAs($this->admin())->get(route('data-quality.index'));

        $response->assertSee($member->code);
    }

    public function test_does_not_flag_members_without_a_deduction_start_date(): void
    {
        $member = Member::factory()->create([
            'is_active' => true,
            'deduction_start_date' => null,
        ]);

        $response = $this->actingAs($this->admin())->get(route('data-quality.index'));

        $response->assertDontSee($member->code);
    }

    public function test_flags_members_with_an_invalid_division_or_department_assignment(): void
    {
        $wrongDivision = \App\Models\Division::factory()->create(['member_type' => Member::MEMBER_TYPE_AGENT]);
        $employeeDivision = \App\Models\Division::factory()->create(['member_type' => Member::MEMBER_TYPE_EMPLOYEE]);
        $department = \App\Models\Department::factory()->for($employeeDivision)->create();
        $member = Member::factory()->create([
            'member_type' => Member::MEMBER_TYPE_EMPLOYEE,
            'division_id' => $wrongDivision->id,
            'department_id' => $department->id,
        ]);

        $response = $this->actingAs($this->admin())->get(route('data-quality.index'));

        $response->assertSee($member->code);
    }

    public function test_flags_duplicate_member_name_and_birthdate_pairs(): void
    {
        $first = Member::factory()->create([
            'first_name' => 'Linda',
            'last_name' => 'Donnelly',
            'birthdate' => '1977-02-06',
        ]);
        $second = Member::factory()->create([
            'first_name' => 'Linda',
            'last_name' => 'Donnelly',
            'birthdate' => '1977-02-06',
        ]);

        $response = $this->actingAs($this->admin())->get(route('data-quality.index'));

        $response->assertSee('Duplicate member records');
        $response->assertSee($first->code);
        $response->assertSee($second->code);
    }

    public function test_flags_paid_reimbursements_without_a_matching_payment_record(): void
    {
        $member = Member::factory()->create();
        $reimbursement = Reimbursement::factory()->for($member)->create([
            'status' => Reimbursement::STATUS_PAID,
            'or_amount' => 3500,
        ]);

        $response = $this->actingAs($this->admin())->get(route('data-quality.index'));

        $response->assertSee($member->code);
        $response->assertSee($reimbursement->or_no);
    }

    public function test_shows_a_message_instead_of_legacy_orphan_counts_when_the_legacy_connection_is_unavailable(): void
    {
        $response = $this->actingAs($this->admin())->get(route('data-quality.index'));

        $response->assertOk();
        $response->assertSee("isn't reachable right now", false);
    }

    public function test_an_admin_can_correct_a_benefit_period(): void
    {
        $member = Member::factory()->create();
        $period = BenefitPeriod::factory()->for($member)->create([
            'from_date' => '1943-04-01',
            'to_date' => '1944-03-31',
            'ghp_amount' => 3600,
            'ghp_used' => 0,
            'ghp_available' => 3600,
        ]);

        $response = $this->actingAs($this->admin())->put(route('benefit-periods.update', $period), [
            'from_date' => '2025-04-01',
            'to_date' => '2026-03-31',
            'ghp_amount' => 3600,
            'ghp_used' => 600,
            'ghp_available' => 3000,
        ]);

        $response->assertRedirect(route('data-quality.index'));

        $period->refresh();
        $this->assertSame('2025-04-01', $period->from_date->toDateString());
        $this->assertSame('2026-03-31', $period->to_date->toDateString());
        $this->assertSame('600.00', (string) $period->ghp_used);
        $this->assertSame('3000.00', (string) $period->ghp_available);
    }

    public function test_a_non_admin_cannot_correct_a_benefit_period(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_CLAIMS_STAFF, 'is_active' => true]);
        $period = BenefitPeriod::factory()->create();

        $this->actingAs($staff)->put(route('benefit-periods.update', $period), [
            'from_date' => '2025-04-01',
            'to_date' => '2026-03-31',
            'ghp_amount' => 3600,
            'ghp_used' => 0,
            'ghp_available' => 3600,
        ])->assertForbidden();
    }

    public function test_correcting_a_benefit_period_requires_to_date_after_from_date(): void
    {
        $period = BenefitPeriod::factory()->create();

        $response = $this->actingAs($this->admin())->put(route('benefit-periods.update', $period), [
            'from_date' => '2025-04-01',
            'to_date' => '2025-01-01', // before from_date
            'ghp_amount' => 3600,
            'ghp_used' => 0,
            'ghp_available' => 3600,
        ]);

        $response->assertSessionHasErrors('to_date');
    }
}
