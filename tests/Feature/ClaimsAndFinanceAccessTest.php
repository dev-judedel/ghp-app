<?php

namespace Tests\Feature;

use App\Models\Dependent;
use App\Models\Member;
use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the permission fix from the audit pass on 2026-09-22 (see task.md
 * § role-based write access): Claims Staff and Finance Staff previously
 * could not create/manage reimbursements, dependents, or amount
 * adjustments at all — only Administrator could, despite the role names
 * implying otherwise. "Undo" actions (unvoid, delete dependent, revert
 * adjustment) deliberately stay admin-only; this file checks both the
 * newly-opened actions and that the admin-only ones are still guarded.
 */
class ClaimsAndFinanceAccessTest extends TestCase
{
    use RefreshDatabase;

    private function claimsStaff(): User
    {
        return User::factory()->create(['role' => User::ROLE_CLAIMS_STAFF, 'is_active' => true]);
    }

    private function financeStaff(): User
    {
        return User::factory()->create(['role' => User::ROLE_FINANCE_STAFF, 'is_active' => true]);
    }

    // ---- Claims Staff: reimbursements ----

    public function test_claims_staff_can_create_a_reimbursement(): void
    {
        $member = Member::factory()->create();

        $response = $this->actingAs($this->claimsStaff())->post(route('members.reimbursements.store', $member), [
            'or_date' => now()->toDateString(),
            'or_amount' => 500,
        ]);

        $response->assertRedirect(route('members.show', $member));
        $this->assertDatabaseHas('reimbursements', ['member_id' => $member->id, 'or_amount' => 500]);
    }

    public function test_claims_staff_can_void_a_reimbursement(): void
    {
        $member = Member::factory()->create();
        $reimbursement = Reimbursement::factory()->for($member)->create();

        $response = $this->actingAs($this->claimsStaff())
            ->post(route('members.reimbursements.void', [$member, $reimbursement]), ['reason' => 'Duplicate entry']);

        $response->assertRedirect(route('members.show', $member));
        $this->assertTrue($reimbursement->fresh()->is_voided);
    }

    public function test_claims_staff_cannot_unvoid_a_reimbursement(): void
    {
        $member = Member::factory()->create();
        $reimbursement = Reimbursement::factory()->for($member)->create(['is_voided' => true]);

        $this->actingAs($this->claimsStaff())
            ->post(route('members.reimbursements.unvoid', [$member, $reimbursement]))
            ->assertForbidden();

        $this->assertTrue($reimbursement->fresh()->is_voided);
    }

    // ---- Claims Staff: dependents ----

    public function test_claims_staff_can_add_a_dependent(): void
    {
        $member = Member::factory()->create();

        $response = $this->actingAs($this->claimsStaff())->post(route('members.dependents.store', $member), [
            'name' => 'Test Dependent',
            'relation' => 'Spouse',
        ]);

        $response->assertRedirect(route('members.show', $member));
        $this->assertDatabaseHas('dependents', ['member_id' => $member->id, 'name' => 'Test Dependent']);
    }

    public function test_claims_staff_cannot_delete_a_dependent(): void
    {
        $member = Member::factory()->create();
        $dependent = Dependent::factory()->for($member)->create();

        $this->actingAs($this->claimsStaff())
            ->delete(route('members.dependents.destroy', [$member, $dependent]))
            ->assertForbidden();

        $this->assertDatabaseHas('dependents', ['id' => $dependent->id]);
    }

    public function test_dependent_actions_are_visible_inline_only_to_authorized_users(): void
    {
        $member = Member::factory()->create();
        $dependent = Dependent::factory()->for($member)->create(['name' => 'Alex Dependent']);
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);

        $this->actingAs($admin)->get(route('members.show', $member))
            ->assertOk()
            ->assertSee('openEditDependent('.$dependent->id.',', false)
            ->assertSee(route('members.dependents.destroy', [$member, $dependent]), false)
            ->assertSee('data-confirm="Remove Alex Dependent as a dependent?"', false)
            ->assertSee('class="btn btn-quiet is-danger">Remove</button>', false)
            ->assertDontSee('More dependent actions');

        $this->actingAs($this->claimsStaff())->get(route('members.show', $member))
            ->assertOk()
            ->assertSee('openEditDependent('.$dependent->id.',', false)
            ->assertDontSee(route('members.dependents.destroy', [$member, $dependent]), false)
            ->assertDontSee('Remove Alex Dependent as a dependent?');
    }

    // ---- Finance Staff: amount adjustments ----

    public function test_finance_staff_can_record_an_amount_adjustment(): void
    {
        $member = Member::factory()->create(['ghp_amount' => 3600]);

        $response = $this->actingAs($this->financeStaff())->post(route('members.amount-adjustments.store', $member), [
            'new_amount' => 4200,
            'reason' => 'Approved salary-grade adjustment',
        ]);

        $response->assertRedirect(route('members.show', $member));
        $this->assertSame('4200.00', (string) $member->fresh()->ghp_amount);
        $this->assertTrue($member->fresh()->ghp_amount_is_manual);
    }

    public function test_finance_staff_cannot_revert_an_amount_adjustment(): void
    {
        $member = Member::factory()->create(['ghp_amount_is_manual' => true]);

        $this->actingAs($this->financeStaff())
            ->post(route('members.amount-adjustments.revert-to-automatic', $member))
            ->assertForbidden();

        $this->assertTrue($member->fresh()->ghp_amount_is_manual);
    }

    // ---- Cross-role: staff can't write outside their own domain ----

    public function test_finance_staff_cannot_create_a_reimbursement(): void
    {
        $member = Member::factory()->create();

        $this->actingAs($this->financeStaff())->post(route('members.reimbursements.store', $member), [
            'or_date' => now()->toDateString(),
            'or_amount' => 500,
        ])->assertForbidden();

        $this->assertDatabaseMissing('reimbursements', ['member_id' => $member->id]);
    }

    public function test_claims_staff_cannot_record_an_amount_adjustment(): void
    {
        $member = Member::factory()->create();

        $this->actingAs($this->claimsStaff())->post(route('members.amount-adjustments.store', $member), [
            'new_amount' => 4200,
            'reason' => 'Should not be allowed',
        ])->assertForbidden();
    }
}
