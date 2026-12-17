<?php

namespace Tests\Feature;

use App\Models\BenefitPeriod;
use App\Models\Department;
use App\Models\Division;
use App\Models\Member;
use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DedicatedFormPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_converted_record_forms_render_on_their_dedicated_pages(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
            'is_active' => true,
        ]);
        $member = Member::factory()->create();
        $claim = Reimbursement::factory()->for($member)->create([
            'status' => Reimbursement::STATUS_APPROVED,
        ]);
        $period = BenefitPeriod::factory()->for($member)->create();
        $division = Division::factory()->create();
        $department = Department::factory()->create(['division_id' => $division->id]);

        $pages = [
            route('members.create'),
            route('members.edit', $member),
            route('members.import.form'),
            route('users.create'),
            route('users.edit', $admin),
            route('members.reimbursements.create', $member),
            route('members.reimbursements.edit', [$member, $claim]),
            route('members.payments.create', [$member, $claim]),
            route('members.amount-adjustments.create', $member),
            route('divisions.create'),
            route('divisions.edit', $division),
            route('departments.create', ['division_id' => $division->id]),
            route('departments.edit', $department),
            route('benefit-periods.edit', $period),
            route('profile.edit'),
        ];

        $this->actingAs($admin);

        foreach ($pages as $page) {
            $this->get($page)
                ->assertOk()
                ->assertSee('data-loading-state', false);
        }
    }

    public function test_member_validation_returns_to_its_dedicated_form_with_old_input(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->from(route('members.create'))
            ->followingRedirects()
            ->post(route('members.store'), [
                'email' => 'not-an-email',
                'member_type' => '0',
                'last_name' => 'Retained',
                'first_name' => 'Input',
                'civil_status' => '0',
                'ghp_amount' => 3600,
            ])
            ->assertOk()
            ->assertSee('value="Retained"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('The email address field must be a valid email address.');
    }

    public function test_major_form_links_replace_the_member_and_profile_modals(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
            'is_active' => true,
        ]);
        $member = Member::factory()->create();

        $this->actingAs($admin)
            ->get(route('members.index'))
            ->assertOk()
            ->assertSee(route('members.create'), false)
            ->assertDontSee('id="addMemberModal"', false)
            ->assertDontSee('id="importMemberModal"', false);

        $this->get(route('members.show', $member))
            ->assertOk()
            ->assertSee(route('members.edit', $member), false)
            ->assertSee(route('members.reimbursements.create', $member), false);

        $this->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('id="profile-details-modal"', false)
            ->assertSee('id="password-modal"', false)
            ->assertSee('class="modal"', false);
    }

    public function test_dedicated_form_pages_keep_their_existing_role_restrictions(): void
    {
        $recordsStaff = User::factory()->create([
            'role' => User::ROLE_RECORDS_STAFF,
            'is_active' => true,
        ]);
        $claimsStaff = User::factory()->create([
            'role' => User::ROLE_CLAIMS_STAFF,
            'is_active' => true,
        ]);
        $financeStaff = User::factory()->create([
            'role' => User::ROLE_FINANCE_STAFF,
            'is_active' => true,
        ]);
        $member = Member::factory()->create();

        $this->actingAs($recordsStaff)->get(route('members.create'))->assertOk();
        $this->actingAs($claimsStaff)->get(route('members.create'))->assertForbidden();
        $this->actingAs($claimsStaff)->get(route('members.amount-adjustments.create', $member))->assertForbidden();
        $this->actingAs($financeStaff)->get(route('members.amount-adjustments.create', $member))->assertOk();
        $this->actingAs($recordsStaff)->get(route('users.create'))->assertForbidden();
    }
}
