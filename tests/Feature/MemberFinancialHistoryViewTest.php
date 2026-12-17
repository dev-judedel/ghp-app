<?php

namespace Tests\Feature;

use App\Models\BenefitPeriod;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Financial history section on the Member Profile is a read-only view of
 * existing records. These tests cover the clean list layout (empty state,
 * human-readable rows, expandable details) and that merely viewing it never
 * writes or changes anything.
 */
class MemberFinancialHistoryViewTest extends TestCase
{
    use RefreshDatabase;

    private function viewer(): User
    {
        return User::factory()->create(['role' => User::ROLE_CLAIMS_STAFF, 'is_active' => true]);
    }

    public function test_a_member_with_no_financial_history_sees_the_empty_state(): void
    {
        $member = Member::factory()->create();

        $this->actingAs($this->viewer())
            ->get(route('members.show', $member))
            ->assertOk()
            ->assertSee('No financial history yet')
            ->assertDontSee('class="fh-summary"', false);
    }

    public function test_a_claim_is_listed_as_a_short_readable_row_with_its_full_explanation_inside_details(): void
    {
        $member = Member::factory()->create();
        Reimbursement::factory()->for($member)->create([
            'status' => Reimbursement::STATUS_SUBMITTED,
            'or_no' => 'OR-7788',
            'or_amount' => 1250,
            'or_date' => now()->toDateString(),
        ]);

        $this->actingAs($this->viewer())
            ->get(route('members.show', $member))
            ->assertOk()
            ->assertSee('Financial history')
            ->assertSee('Benefit credited')
            ->assertSee('Total used')
            ->assertSee('Current balance')
            ->assertSee('Hospitalization claim')
            ->assertSee('OR-7788')
            // The long explanation is still on the page, inside the expandable details.
            ->assertSee('class="fh-detail"', false)
            ->assertSee('Submitted and waiting for review');
    }

    public function test_viewing_the_financial_history_does_not_create_or_change_any_record(): void
    {
        $member = Member::factory()->create();
        $claim = Reimbursement::factory()->for($member)->create([
            'status' => Reimbursement::STATUS_APPROVED,
            'or_amount' => 900,
            'or_date' => now()->toDateString(),
        ]);

        $counts = fn () => [
            Reimbursement::count(),
            Payment::count(),
            BenefitPeriod::count(),
        ];

        $before = $counts();
        $claimBefore = $claim->fresh()->only(['status', 'or_amount', 'is_voided']);

        $this->actingAs($this->viewer())->get(route('members.show', $member))->assertOk();

        $this->assertSame($before, $counts());
        $this->assertEquals($claimBefore, $claim->fresh()->only(['status', 'or_amount', 'is_voided']));
    }

    public function test_a_voided_claim_is_still_listed_and_labelled_as_voided(): void
    {
        $member = Member::factory()->create();
        $claim = Reimbursement::factory()->for($member)->create([
            'status' => Reimbursement::STATUS_APPROVED,
            'or_amount' => 400,
            'or_date' => now()->toDateString(),
        ]);
        $claim->void('Entered in error');

        $this->actingAs($this->viewer())
            ->get(route('members.show', $member))
            ->assertOk()
            ->assertSee('Hospitalization claim — Voided')
            ->assertSee('Entered in error');
    }
}
