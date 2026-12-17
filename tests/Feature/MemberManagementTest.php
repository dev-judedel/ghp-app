<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\BenefitPeriod;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class MemberManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_page_renders_a_clickable_benefit_period_information_card(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);
        $member = Member::factory()->create();
        BenefitPeriod::factory()->create([
            'member_id' => $member->id,
            'from_date' => '2026-04-01',
            'to_date' => '2027-03-31',
            'ghp_amount' => 3600,
            'ghp_used' => 500,
            'ghp_available' => 3100,
        ]);

        $this->actingAs($admin)->get(route('members.show', $member))
            ->assertOk()
            ->assertSee('openBenefitPeriod', false)
            ->assertSee('Benefits period')
            ->assertSee('Start date')
            ->assertSee('End date')
            ->assertSee('Total benefit limit')
            ->assertSee('Benefits used')
            ->assertSee('Benefits available');
    }

    public function test_generate_benefit_period_creates_once_and_rejects_a_second_request(): void
    {
        $this->travelTo(Carbon::parse('2026-09-29'));
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = Member::factory()->create([
            'is_active' => true,
            'deduction_start_date' => '2026-04-01',
        ]);

        $this->actingAs($admin)
            ->post(route('members.generate-benefit-period', $member))
            ->assertRedirect(route('members.show', $member));

        $this->assertTrue($member->benefitPeriods()
            ->whereDate('from_date', '2026-04-01')
            ->whereDate('to_date', '2027-03-31')
            ->exists());

        $member->update(['is_active' => false, 'deduction_start_date' => null]);

        $this->post(route('members.generate-benefit-period', $member))
            ->assertSessionHas('status', 'This benefit period has already been generated and cannot be generated again.');

        $this->assertSame(1, $member->benefitPeriods()->count());
    }

    public function test_generate_button_reflects_the_persisted_current_period_state(): void
    {
        $this->travelTo(Carbon::parse('2026-09-29'));
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = Member::factory()->create([
            'is_active' => true,
            'deduction_start_date' => '2026-04-01',
        ]);

        $this->actingAs($admin)
            ->get(route('members.show', $member))
            ->assertSee('Generate Benefit Period')
            ->assertDontSee('Already Generated');

        BenefitPeriod::factory()->for($member)->create([
            'from_date' => '2026-04-01',
            'to_date' => '2027-03-31',
        ]);

        $this->get(route('members.show', $member))
            ->assertSee('Already Generated')
            ->assertDontSee('Generate Benefit Period');
    }

    public function test_double_submission_creates_only_one_period(): void
    {
        $this->travelTo(Carbon::parse('2026-09-29'));
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = Member::factory()->create([
            'is_active' => true,
            'deduction_start_date' => '2026-04-01',
        ]);

        $this->actingAs($admin)->post(route('members.generate-benefit-period', $member))->assertRedirect();
        $this->post(route('members.generate-benefit-period', $member))
            ->assertSessionHas('status', 'This benefit period has already been generated and cannot be generated again.');

        $this->assertSame(1, $member->benefitPeriods()->count());
    }

    public function test_different_coverage_years_can_each_be_generated(): void
    {
        $this->travelTo(Carbon::parse('2026-09-29'));
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = Member::factory()->create([
            'is_active' => true,
            'deduction_start_date' => '2026-04-01',
        ]);

        $this->actingAs($admin)->post(route('members.generate-benefit-period', $member))->assertRedirect();

        $this->travelTo(Carbon::parse('2027-04-01'));
        $this->post(route('members.generate-benefit-period', $member))->assertRedirect();

        $this->assertTrue($member->benefitPeriods()
            ->whereDate('from_date', '2026-04-01')
            ->whereDate('to_date', '2027-03-31')
            ->exists());
        $this->assertTrue($member->benefitPeriods()
            ->whereDate('from_date', '2027-04-01')
            ->whereDate('to_date', '2028-03-31')
            ->exists());
        $this->assertSame(2, $member->benefitPeriods()->count());
    }

    public function test_database_rejects_duplicate_member_coverage_periods(): void
    {
        $member = Member::factory()->create();
        $attributes = [
            'member_id' => $member->id,
            'from_date' => '2026-04-01',
            'to_date' => '2027-03-31',
        ];
        BenefitPeriod::factory()->create($attributes);

        try {
            BenefitPeriod::factory()->create($attributes);
            $this->fail('The database should reject a duplicate member coverage period.');
        } catch (QueryException) {
            $this->assertSame(1, $member->benefitPeriods()->count());
        }
    }

    // No special setUp() needed for email validation — StoreMemberRequest/
    // UpdateMemberRequest skip the DNS/MX lookup in the testing environment
    // (see HasEmailRule), so these tests don't depend on real network access.

    private function validMemberPayload(array $overrides = []): array
    {
        return array_merge([
            'email' => 'juan@example.test',
            'member_type' => '0',
            'last_name' => 'Dela Cruz',
            'first_name' => 'Juan',
            'ghp_amount' => 3600,
        ], $overrides);
    }

    public function test_creating_a_member_auto_generates_an_alsc_code(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->post(route('members.store'), $this->validMemberPayload());

        $member = Member::where('email', 'juan@example.test')->firstOrFail();

        $this->assertMatchesRegularExpression('/^ALSC-\d{6}$/', $member->code);
    }

    public function test_leaving_the_code_field_blank_auto_generates_one(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->post(route('members.store'), $this->validMemberPayload([
            'email' => 'juan2@example.test',
            // no 'code' key at all — matches leaving the field blank in the form
        ]));

        $member = Member::where('email', 'juan2@example.test')->firstOrFail();

        $this->assertMatchesRegularExpression('/^ALSC-\d{6}$/', $member->code);
    }

    public function test_the_admin_can_type_their_own_member_code(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->post(route('members.store'), $this->validMemberPayload([
            'code' => 'CUSTOM-001',
            'email' => 'juan3@example.test',
        ]));

        $member = Member::where('email', 'juan3@example.test')->firstOrFail();

        $this->assertSame('CUSTOM-001', $member->code);
    }

    public function test_a_manually_entered_duplicate_code_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Member::factory()->create(['code' => 'DUPLICATE-1']);

        $this->actingAs($admin)
            ->post(route('members.store'), $this->validMemberPayload([
                'code' => 'DUPLICATE-1',
                'email' => 'juan4@example.test',
            ]))
            ->assertSessionHasErrors('code');

        $this->assertDatabaseMissing('members', ['email' => 'juan4@example.test']);
    }

    public function test_same_name_and_birthdate_requires_duplicate_confirmation(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);
        Member::factory()->create([
            'code' => 'EXISTING-1',
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'birthdate' => '1995-01-01',
        ]);

        $payload = $this->validMemberPayload([
            'code' => 'NEW-1',
            'email' => 'juan.duplicate@example.test',
            'first_name' => 'JUAN',
            'last_name' => 'Dela-Cruz',
            'birthdate' => '1995-01-01',
        ]);

        $this->actingAs($admin)->post(route('members.store'), $payload)
            ->assertSessionHasErrors('duplicate_match')
            ->assertSessionHas('member_duplicate_matches');

        $this->assertDatabaseMissing('members', ['email' => 'juan.duplicate@example.test']);
    }

    public function test_possible_duplicate_can_be_created_after_explicit_confirmation(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);
        Member::factory()->create([
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'birthdate' => '1995-01-01',
        ]);

        $response = $this->actingAs($admin)->post(route('members.store'), $this->validMemberPayload([
            'code' => 'NEW-2',
            'email' => 'juan.confirmed@example.test',
            'first_name' => 'JUAN',
            'last_name' => 'Dela Cruz',
            'birthdate' => '1995-01-01',
            'duplicate_confirmation' => '1',
        ]));

        $response->assertRedirect();
        $this->assertDatabaseHas('members', ['email' => 'juan.confirmed@example.test']);
    }

    public function test_same_name_with_a_different_birthdate_is_not_blocked_after_review(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);
        Member::factory()->create([
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'birthdate' => '1995-01-01',
        ]);

        $response = $this->actingAs($admin)->post(route('members.store'), $this->validMemberPayload([
            'code' => 'NEW-3',
            'email' => 'juan.different@example.test',
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'birthdate' => '1998-03-10',
            'duplicate_confirmation' => '1',
        ]));

        $response->assertRedirect();
        $this->assertDatabaseHas('members', ['email' => 'juan.different@example.test']);
    }

    public function test_editing_a_member_without_identity_changes_does_not_match_itself(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);
        $member = Member::factory()->create([
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'birthdate' => '1995-01-01',
        ]);

        $response = $this->actingAs($admin)->put(route('members.update', $member), [
            'code' => $member->code,
            'member_type' => $member->member_type,
            'first_name' => $member->first_name,
            'last_name' => $member->last_name,
            'middle_name' => $member->middle_name,
            'birthdate' => $member->birthdate->toDateString(),
            'email' => $member->email,
        ]);

        $response->assertRedirect(route('members.show', $member));
        $response->assertSessionDoesntHaveErrors(['duplicate_match']);
    }

    public function test_email_is_required_when_creating_a_member(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $payload = $this->validMemberPayload();
        unset($payload['email']);

        $this->actingAs($admin)
            ->post(route('members.store'), $payload)
            ->assertSessionHasErrors('email');
    }

    /**
     * Regression guard for a real bug found 2026-09-22 (see task.md): the
     * Add Member form had no email input field, even though StoreMemberRequest requires one — every real
     * submission through the UI failed validation on a field nobody could
     * see or fill in. Posting a payload directly (as every other test in
     * this file does) can never catch that class of bug, since it bypasses
     * the actual HTML form; this checks the rendered page itself.
     */
    public function test_the_add_member_form_has_an_email_field(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->get(route('members.create'))
            ->assertSee('name="email"', false);
    }

    /**
     * Companion regression guard to the one above (see task.md § 2.14 and
     * the follow-up right after it): the member profile page never showed
     * the email at all, on top of the Add form never collecting it.
     */
    public function test_the_member_profile_page_shows_the_email(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = Member::factory()->create(['email' => 'juan.delacruz@example.test']);

        $this->actingAs($admin)->get(route('members.show', $member))
            ->assertSee('juan.delacruz@example.test');
    }

    public function test_duplicate_member_email_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Member::factory()->create(['email' => 'taken@example.test']);

        $this->actingAs($admin)
            ->post(route('members.store'), $this->validMemberPayload(['email' => 'taken@example.test']))
            ->assertSessionHasErrors('email');
    }

    public function test_an_admin_can_deactivate_an_active_member(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = Member::factory()->create(['is_active' => true]);

        $this->actingAs($admin)
            ->patch(route('members.update-status', $member), ['resignation_date' => '2026-09-18'])
            ->assertRedirect();

        $this->assertFalse($member->fresh()->is_active);
    }

    public function test_an_admin_can_reactivate_an_inactive_member(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = Member::factory()->create(['is_active' => false]);

        $this->actingAs($admin)->patch(route('members.update-status', $member));

        $this->assertTrue($member->fresh()->is_active);
    }

    public function test_bulk_deactivate_deactivates_all_selected_members(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $memberA = Member::factory()->create(['is_active' => true]);
        $memberB = Member::factory()->create(['is_active' => true]);

        $this->actingAs($admin)->post(route('members.bulk-action'), [
            'member_ids' => [$memberA->id, $memberB->id],
            'bulk_action' => 'deactivate',
        ])->assertRedirect();

        $this->assertFalse($memberA->fresh()->is_active);
        $this->assertFalse($memberB->fresh()->is_active);
    }

    public function test_bulk_activate_activates_all_selected_members(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $memberA = Member::factory()->create(['is_active' => false]);
        $memberB = Member::factory()->create(['is_active' => false]);

        $this->actingAs($admin)->post(route('members.bulk-action'), [
            'member_ids' => [$memberA->id, $memberB->id],
            'bulk_action' => 'activate',
        ])->assertRedirect();

        $this->assertTrue($memberA->fresh()->is_active);
        $this->assertTrue($memberB->fresh()->is_active);
    }

    public function test_individual_row_action_only_affects_the_one_member(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $target = Member::factory()->create(['is_active' => true]);
        $other = Member::factory()->create(['is_active' => true]);

        $this->actingAs($admin)->patch(route('members.update-status', $target), ['resignation_date' => '2026-09-18']);

        $this->assertFalse($target->fresh()->is_active);
        $this->assertTrue($other->fresh()->is_active); // untouched by the individual action
    }

    public function test_bulk_generate_benefit_period_still_works(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = Member::factory()->create([
            'is_active' => true,
            'deduction_start_date' => now()->subYear(),
        ]);

        $this->actingAs($admin)->post(route('members.bulk-action'), [
            'member_ids' => [$member->id],
            'bulk_action' => 'generate_benefit_period',
        ])->assertRedirect();

        $this->assertTrue($member->benefitPeriods()->exists());
    }

    public function test_bulk_generate_skips_a_period_that_was_already_generated(): void
    {
        $this->travelTo(Carbon::parse('2026-09-29'));
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = Member::factory()->create([
            'is_active' => true,
            'deduction_start_date' => '2026-04-01',
        ]);
        BenefitPeriod::factory()->for($member)->create([
            'from_date' => '2026-04-01',
            'to_date' => '2027-03-31',
        ]);

        $this->actingAs($admin)->post(route('members.bulk-action'), [
            'member_ids' => [$member->id],
            'bulk_action' => 'generate_benefit_period',
        ])->assertSessionHas('status', 'Generated this year\'s benefit period for 0 member(s). Skipped 1 already generated.');

        $this->assertSame(1, $member->benefitPeriods()->count());
    }
}
