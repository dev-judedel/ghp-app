<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the duplicate-OR-number safeguard added 2026-09-22 (see task.md):
 * an OR (Official Receipt) number identifies one specific transaction, so
 * entering the same number twice for the same member is blocked outright
 * — decided by the project owner as a deliberate anti-duplicate-payment
 * safety measure, not guessed.
 */
class ReimbursementValidationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);
    }

    public function test_a_duplicate_or_number_for_the_same_member_is_rejected(): void
    {
        $member = Member::factory()->create();
        Reimbursement::factory()->for($member)->create(['or_no' => 'OR-1001']);

        $response = $this->actingAs($this->admin())->post(route('members.reimbursements.store', $member), [
            'or_no' => 'OR-1001',
            'or_date' => now()->toDateString(),
            'or_amount' => 500,
        ]);

        $response->assertSessionHasErrors('or_no');
        $this->assertSame(1, Reimbursement::where('member_id', $member->id)->where('or_no', 'OR-1001')->count());
    }

    public function test_the_same_or_number_is_allowed_for_a_different_member(): void
    {
        $memberA = Member::factory()->create();
        $memberB = Member::factory()->create();
        Reimbursement::factory()->for($memberA)->create(['or_no' => 'OR-2002']);

        $response = $this->actingAs($this->admin())->post(route('members.reimbursements.store', $memberB), [
            'or_no' => 'OR-2002',
            'or_date' => now()->toDateString(),
            'or_amount' => 500,
        ]);

        $response->assertSessionDoesntHaveErrors('or_no');
        $this->assertDatabaseHas('reimbursements', ['member_id' => $memberB->id, 'or_no' => 'OR-2002']);
    }

    public function test_an_or_number_is_reusable_once_the_original_is_voided(): void
    {
        $member = Member::factory()->create();
        Reimbursement::factory()->for($member)->create(['or_no' => 'OR-3003', 'is_voided' => true]);

        $response = $this->actingAs($this->admin())->post(route('members.reimbursements.store', $member), [
            'or_no' => 'OR-3003',
            'or_date' => now()->toDateString(),
            'or_amount' => 500,
        ]);

        $response->assertSessionDoesntHaveErrors('or_no');
        $this->assertSame(2, Reimbursement::where('member_id', $member->id)->where('or_no', 'OR-3003')->count());
    }

    public function test_editing_a_reimbursement_without_changing_its_or_number_does_not_flag_itself(): void
    {
        $member = Member::factory()->create();
        $reimbursement = Reimbursement::factory()->for($member)->create(['or_no' => 'OR-4004', 'or_amount' => 500]);

        $response = $this->actingAs($this->admin())->put(route('members.reimbursements.update', [$member, $reimbursement]), [
            'or_no' => 'OR-4004',
            'or_date' => $reimbursement->or_date->toDateString(),
            'or_amount' => 600,
        ]);

        $response->assertSessionDoesntHaveErrors('or_no');
        $this->assertSame('600.00', (string) $reimbursement->fresh()->or_amount);
    }

    public function test_multiple_reimbursements_with_no_or_number_are_all_allowed(): void
    {
        $member = Member::factory()->create();
        Reimbursement::factory()->for($member)->create(['or_no' => null]);

        $response = $this->actingAs($this->admin())->post(route('members.reimbursements.store', $member), [
            'or_date' => now()->toDateString(),
            'or_amount' => 500,
        ]);

        $response->assertSessionDoesntHaveErrors('or_no');
        $this->assertSame(2, Reimbursement::where('member_id', $member->id)->whereNull('or_no')->count());
    }
}
