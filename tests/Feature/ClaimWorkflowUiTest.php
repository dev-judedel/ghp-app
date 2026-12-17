<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Payment;
use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Claim workflow controls on the member page (submit / review / approve /
 * reject). The backend transitions are covered by ReimbursementWorkflowTest;
 * these tests cover who sees which button and who can drive each route.
 */
class ClaimWorkflowUiTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function claim(string $status, array $extra = []): Reimbursement
    {
        return Reimbursement::factory()->for(Member::factory()->create())->create($extra + [
            'status' => $status,
            'or_amount' => 1500,
        ]);
    }

    private function url(string $action, Reimbursement $claim): string
    {
        return route("members.reimbursements.{$action}", [$claim->member, $claim]);
    }

    private function page(User $user, Reimbursement $claim): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)->get(route('members.show', $claim->member))->assertOk();
    }

    // ---- Which button appears for which status -------------------------

    public function test_a_draft_claim_offers_submit_only(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_DRAFT);

        $this->page($this->userWithRole(User::ROLE_CLAIMS_STAFF), $claim)
            ->assertSee($this->url('submit', $claim), false)
            ->assertDontSee($this->url('review', $claim), false)
            ->assertDontSee($this->url('approve', $claim), false);
    }

    public function test_a_submitted_claim_offers_start_review_only(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_SUBMITTED);

        $this->page($this->userWithRole(User::ROLE_CLAIMS_STAFF), $claim)
            ->assertSee('Start review')
            ->assertSee($this->url('review', $claim), false)
            ->assertDontSee($this->url('submit', $claim), false)
            ->assertDontSee($this->url('approve', $claim), false);
    }

    public function test_a_claim_under_review_offers_approve_and_reject(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_UNDER_REVIEW);

        $this->page($this->userWithRole(User::ROLE_CLAIMS_STAFF), $claim)
            ->assertSee($this->url('approve', $claim), false)
            ->assertSee("openRejectReimbursement({$claim->id},", false)
            ->assertDontSee($this->url('review', $claim), false)
            ->assertDontSee('More claim actions')
            ->assertSee('Reject claim');
    }

    public function test_a_rejected_claim_shows_its_reason_and_offers_resubmit(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_REJECTED, ['reject_reason' => 'Receipt is illegible']);

        $this->page($this->userWithRole(User::ROLE_CLAIMS_STAFF), $claim)
            ->assertSee('Receipt is illegible')
            ->assertSee('Resubmit')
            ->assertSee($this->url('submit', $claim), false);
    }

    public function test_approved_and_paid_claims_offer_no_claims_workflow_buttons(): void
    {
        foreach ([Reimbursement::STATUS_APPROVED, Reimbursement::STATUS_FOR_PAYMENT, Reimbursement::STATUS_PAID] as $status) {
            $claim = $this->claim($status);

            $this->page($this->userWithRole(User::ROLE_CLAIMS_STAFF), $claim)
                ->assertDontSee($this->url('submit', $claim), false)
                ->assertDontSee($this->url('review', $claim), false)
                ->assertDontSee($this->url('approve', $claim), false)
                ->assertDontSee("openRejectReimbursement({$claim->id},", false);
        }
    }

    public function test_a_voided_claim_offers_no_workflow_buttons(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_UNDER_REVIEW);
        $claim->void('Entered in error');

        $this->page($this->userWithRole(User::ROLE_CLAIMS_STAFF), $claim)
            ->assertDontSee($this->url('approve', $claim), false)
            ->assertDontSee("openRejectReimbursement({$claim->id},", false);
    }

    // ---- Which roles see the buttons -----------------------------------

    public function test_administrator_and_claims_staff_see_the_buttons(): void
    {
        foreach ([User::ROLE_ADMINISTRATOR, User::ROLE_CLAIMS_STAFF] as $role) {
            $claim = $this->claim(Reimbursement::STATUS_DRAFT);

            $this->page($this->userWithRole($role), $claim)->assertSee($this->url('submit', $claim), false);
        }
    }

    public function test_finance_and_records_staff_do_not_see_the_buttons(): void
    {
        foreach ([User::ROLE_FINANCE_STAFF, User::ROLE_RECORDS_STAFF] as $role) {
            $draft = $this->claim(Reimbursement::STATUS_DRAFT);
            $review = $this->claim(Reimbursement::STATUS_UNDER_REVIEW);

            $this->page($this->userWithRole($role), $draft)->assertDontSee($this->url('submit', $draft), false);
            $this->page($this->userWithRole($role), $review)
                ->assertDontSee($this->url('approve', $review), false)
                ->assertDontSee("openRejectReimbursement({$review->id},", false);
        }
    }

    // ---- Driving the workflow ------------------------------------------

    public function test_claims_staff_can_take_a_claim_from_draft_to_approved(): void
    {
        $claims = $this->userWithRole(User::ROLE_CLAIMS_STAFF);
        $claim = $this->claim(Reimbursement::STATUS_DRAFT);

        $this->actingAs($claims)->post($this->url('submit', $claim))->assertRedirect();
        $this->assertSame(Reimbursement::STATUS_SUBMITTED, $claim->fresh()->status);

        $this->actingAs($claims)->post($this->url('review', $claim))->assertRedirect();
        $this->assertSame(Reimbursement::STATUS_UNDER_REVIEW, $claim->fresh()->status);

        $this->actingAs($claims)->post($this->url('approve', $claim))->assertRedirect();

        $claim->refresh();
        $this->assertSame(Reimbursement::STATUS_APPROVED, $claim->status);
        $this->assertSame($claims->id, $claim->approver_id);
        $this->assertNotNull($claim->approved_at);
    }

    public function test_rejecting_stores_the_reason_and_the_claim_can_be_resubmitted(): void
    {
        $claims = $this->userWithRole(User::ROLE_CLAIMS_STAFF);
        $claim = $this->claim(Reimbursement::STATUS_UNDER_REVIEW);

        $this->actingAs($claims)->post($this->url('reject', $claim), ['reason' => 'OR number does not match'])->assertRedirect();

        $claim->refresh();
        $this->assertSame(Reimbursement::STATUS_REJECTED, $claim->status);
        $this->assertSame('OR number does not match', $claim->reject_reason);
        $this->assertNotNull($claim->rejected_at);

        $this->actingAs($claims)->post($this->url('submit', $claim))->assertRedirect();
        $this->assertSame(Reimbursement::STATUS_SUBMITTED, $claim->fresh()->status);
    }

    public function test_workflow_steps_cannot_be_skipped(): void
    {
        $claims = $this->userWithRole(User::ROLE_CLAIMS_STAFF);
        $draft = $this->claim(Reimbursement::STATUS_DRAFT);
        $submitted = $this->claim(Reimbursement::STATUS_SUBMITTED);

        $this->actingAs($claims)->post($this->url('approve', $draft))->assertSessionHasErrors('status');
        $this->actingAs($claims)->post($this->url('reject', $submitted), ['reason' => 'x'])->assertSessionHasErrors('status');

        $this->assertSame(Reimbursement::STATUS_DRAFT, $draft->fresh()->status);
        $this->assertSame(Reimbursement::STATUS_SUBMITTED, $submitted->fresh()->status);
    }

    public function test_other_roles_cannot_drive_the_claims_workflow(): void
    {
        foreach ([User::ROLE_FINANCE_STAFF, User::ROLE_RECORDS_STAFF, User::ROLE_VIEWER_MANAGEMENT] as $role) {
            $user = $this->userWithRole($role);

            foreach ([
                ['submit', Reimbursement::STATUS_DRAFT],
                ['review', Reimbursement::STATUS_SUBMITTED],
                ['approve', Reimbursement::STATUS_UNDER_REVIEW],
                ['reject', Reimbursement::STATUS_UNDER_REVIEW],
            ] as [$action, $status]) {
                $claim = $this->claim($status);

                $this->actingAs($user)->post($this->url($action, $claim), ['reason' => 'x'])->assertForbidden();
                $this->assertSame($status, $claim->fresh()->status, "{$role} moved a claim via {$action}");
            }
        }
    }

    public function test_a_claim_cannot_be_advanced_through_another_members_url(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_DRAFT);
        $other = Member::factory()->create();

        $this->actingAs($this->userWithRole(User::ROLE_CLAIMS_STAFF))
            ->post(route('members.reimbursements.submit', [$other, $claim]))
            ->assertSessionHasErrors('status');

        $this->assertSame(Reimbursement::STATUS_DRAFT, $claim->fresh()->status);
    }

    // ---- Audit log and end-to-end --------------------------------------

    public function test_status_changes_are_written_to_the_activity_log(): void
    {
        $claims = $this->userWithRole(User::ROLE_CLAIMS_STAFF);
        $claim = $this->claim(Reimbursement::STATUS_DRAFT);

        $this->actingAs($claims)->post($this->url('submit', $claim));

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'reimbursement',
            'subject_type' => Reimbursement::class,
            'subject_id' => $claim->id,
            'causer_id' => $claims->id,
        ]);
    }

    public function test_a_claim_flows_from_draft_to_paid_across_the_two_roles(): void
    {
        $claims = $this->userWithRole(User::ROLE_CLAIMS_STAFF);
        $finance = $this->userWithRole(User::ROLE_FINANCE_STAFF);
        $claim = $this->claim(Reimbursement::STATUS_DRAFT);

        foreach (['submit', 'review', 'approve'] as $action) {
            $this->actingAs($claims)->post($this->url($action, $claim))->assertRedirect();
        }

        // Only now does Finance get the payment controls.
        $this->page($finance, $claim)
            ->assertSee(route('members.payments.create', [$claim->member, $claim]), false)
            ->assertDontSee('More claim actions')
            ->assertSee('Queue for payment');

        $this->actingAs($finance)->post(route('members.payments.store', [$claim->member, $claim]), [
            'payment_date' => now()->toDateString(),
            'amount' => 1500,
            'payment_method' => 'check',
            'check_number' => 'CHK-E2E',
        ])->assertSessionHasNoErrors();

        $this->assertSame(Reimbursement::STATUS_PAID, $claim->fresh()->status);
        $this->assertSame(1, Payment::where('reimbursement_id', $claim->id)->count());
    }
}
