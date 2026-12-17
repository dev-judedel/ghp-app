<?php

namespace Tests\Feature;

use App\Models\BenefitPeriod;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Reimbursement;
use App\Models\User;
use App\Services\BenefitAccrualService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Claim status now decides whether a reimbursement counts against the GHP
 * fund (Draft and Rejected do not; Submitted through Paid and Imported do),
 * and reimbursements imported before the workflow existed carry the terminal
 * 'legacy' status instead of looking like unsubmitted drafts.
 */
class ClaimFundImpactTest extends TestCase
{
    use RefreshDatabase;

    private const BACKFILL = 'database/migrations/2026_10_06_100000_backfill_legacy_reimbursement_status.php';

    private function userWithRole(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    /** An active Employee whose accrual starts at the beginning of the current coverage year. */
    private function member(): Member
    {
        [$from] = app(BenefitAccrualService::class)->coveragePeriod(Member::MEMBER_TYPE_EMPLOYEE, now());

        return Member::factory()->create([
            'member_type' => Member::MEMBER_TYPE_EMPLOYEE,
            'is_active' => true,
            'deduction_start_date' => $from->toDateString(),
        ]);
    }

    private function claim(Member $member, string $status, float $amount = 100): Reimbursement
    {
        return Reimbursement::factory()->for($member)->create([
            'status' => $status,
            'or_amount' => $amount,
            'or_date' => now()->toDateString(),
        ]);
    }

    private function used(Member $member): float
    {
        return app(BenefitAccrualService::class)->calculate($member->fresh()->load('dependents'))['used'];
    }

    private function period(Member $member): BenefitPeriod
    {
        return BenefitPeriod::query()->where('member_id', $member->id)->firstOrFail();
    }

    private function url(string $action, Reimbursement $claim): string
    {
        return route("members.reimbursements.{$action}", [$claim->member, $claim]);
    }

    // ---- Which statuses count -------------------------------------------

    public function test_draft_and_rejected_claims_do_not_reduce_the_fund(): void
    {
        foreach ([Reimbursement::STATUS_DRAFT, Reimbursement::STATUS_REJECTED] as $status) {
            $member = $this->member();
            $this->claim($member, $status);

            $this->assertEquals(0.0, $this->used($member), "A {$status} claim should not count against the fund.");
        }
    }

    public function test_every_other_status_counts_against_the_fund(): void
    {
        foreach ([
            Reimbursement::STATUS_SUBMITTED,
            Reimbursement::STATUS_UNDER_REVIEW,
            Reimbursement::STATUS_APPROVED,
            Reimbursement::STATUS_FOR_PAYMENT,
            Reimbursement::STATUS_PAID,
            Reimbursement::STATUS_LEGACY,
        ] as $status) {
            $member = $this->member();
            $this->claim($member, $status);

            $this->assertEquals(100.0, $this->used($member), "A {$status} claim should count against the fund.");
        }
    }

    public function test_a_voided_claim_never_counts_whatever_its_status(): void
    {
        $member = $this->member();
        $claim = $this->claim($member, Reimbursement::STATUS_APPROVED);
        $claim->void('Entered in error');

        $this->assertEquals(0.0, $this->used($member));
    }

    // ---- The stored balance follows the status --------------------------

    public function test_filing_a_claim_does_not_reduce_the_balance_until_it_is_submitted(): void
    {
        $member = $this->member();
        $claims = $this->userWithRole(User::ROLE_CLAIMS_STAFF);

        $this->actingAs($claims)->post(route('members.reimbursements.store', $member), [
            'or_date' => now()->toDateString(),
            'or_amount' => 100,
        ])->assertRedirect();

        $claim = Reimbursement::where('member_id', $member->id)->firstOrFail();
        $this->assertSame(Reimbursement::STATUS_DRAFT, $claim->status);
        $this->assertEquals(0.0, (float) $this->period($member)->ghp_used);

        $this->actingAs($claims)->post($this->url('submit', $claim))->assertRedirect();

        $this->assertEquals(100.0, (float) $this->period($member)->ghp_used);
    }

    public function test_rejecting_releases_the_amount_and_resubmitting_counts_it_again(): void
    {
        $member = $this->member();
        $claims = $this->userWithRole(User::ROLE_CLAIMS_STAFF);
        $claim = $this->claim($member, Reimbursement::STATUS_SUBMITTED);

        $this->actingAs($claims)->post($this->url('review', $claim))->assertRedirect();
        $this->assertEquals(100.0, (float) $this->period($member)->ghp_used);
        $availableWhileCounted = (float) $this->period($member)->ghp_available;

        $this->actingAs($claims)->post($this->url('reject', $claim), ['reason' => 'Receipt is illegible'])->assertRedirect();
        $this->assertEquals(0.0, (float) $this->period($member)->ghp_used);
        $this->assertGreaterThan($availableWhileCounted, (float) $this->period($member)->ghp_available);

        $this->actingAs($claims)->post($this->url('submit', $claim))->assertRedirect();
        $this->assertEquals(100.0, (float) $this->period($member)->ghp_used);
        $this->assertEquals($availableWhileCounted, (float) $this->period($member)->ghp_available);
    }

    public function test_approving_and_queueing_for_payment_do_not_change_the_balance(): void
    {
        $member = $this->member();
        $admin = $this->userWithRole(User::ROLE_ADMINISTRATOR);
        $claim = $this->claim($member, Reimbursement::STATUS_UNDER_REVIEW);

        $this->actingAs($admin)->post($this->url('approve', $claim))->assertRedirect();
        $this->assertEquals(100.0, (float) $this->period($member)->ghp_used);

        $this->actingAs($admin)->post($this->url('for-payment', $claim))->assertRedirect();
        $this->assertEquals(100.0, (float) $this->period($member)->ghp_used);
    }

    // ---- Legacy (imported) claims ---------------------------------------

    public function test_a_legacy_claim_has_no_workflow_actions_and_cannot_be_paid(): void
    {
        $member = $this->member();
        $claims = $this->userWithRole(User::ROLE_CLAIMS_STAFF);
        $finance = $this->userWithRole(User::ROLE_FINANCE_STAFF);
        $claim = Reimbursement::factory()->legacy()->for($member)->create([
            'or_amount' => 100,
            'or_date' => now()->toDateString(),
        ]);

        foreach (Reimbursement::STATUSES as $status) {
            $this->assertFalse($claim->canTransitionTo($status), "A legacy claim must not be able to move to {$status}.");
        }

        foreach (['submit', 'review', 'approve', 'reject', 'for-payment'] as $action) {
            $actor = $action === 'for-payment' ? $finance : $claims;

            $this->actingAs($actor)->post($this->url($action, $claim), ['reason' => 'x'])->assertSessionHasErrors('status');
        }

        $this->actingAs($finance)->post(route('members.payments.store', [$member, $claim]), [
            'payment_date' => now()->toDateString(),
            'amount' => 100,
            'payment_method' => 'check',
        ]);

        $this->assertSame(Reimbursement::STATUS_LEGACY, $claim->fresh()->status);
        $this->assertSame(0, Payment::where('reimbursement_id', $claim->id)->count());
    }

    public function test_a_legacy_claim_shows_an_imported_badge_and_no_workflow_buttons(): void
    {
        $member = $this->member();
        $claim = Reimbursement::factory()->legacy()->for($member)->create(['or_date' => now()->toDateString()]);

        foreach ([User::ROLE_CLAIMS_STAFF, User::ROLE_FINANCE_STAFF] as $role) {
            $this->actingAs($this->userWithRole($role))
                ->get(route('members.show', $member))
                ->assertOk()
                ->assertSee('badge-legacy', false)
                ->assertDontSee($this->url('submit', $claim), false)
                ->assertDontSee($this->url('review', $claim), false)
                ->assertDontSee($this->url('approve', $claim), false)
                ->assertDontSee(route('members.payments.create', [$member, $claim]));
        }
    }

    public function test_legacy_claims_are_not_counted_as_drafts_on_the_dashboard(): void
    {
        $member = $this->member();
        $this->claim($member, Reimbursement::STATUS_DRAFT);
        Reimbursement::factory()->legacy()->for($member)->create(['or_date' => now()->toDateString()]);

        $this->actingAs($this->userWithRole(User::ROLE_CLAIMS_STAFF))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('draftClaims', 1);
    }

    // ---- Backfill migration ---------------------------------------------

    public function test_the_backfill_only_converts_untouched_pre_workflow_drafts(): void
    {
        $member = Member::factory()->create();

        $oldDraft = Reimbursement::factory()->for($member)->create([
            'status' => Reimbursement::STATUS_DRAFT,
            'created_at' => '2026-07-23 10:00:00',
            'updated_at' => '2026-07-23 10:00:00',
        ]);
        $newDraft = Reimbursement::factory()->for($member)->create([
            'status' => Reimbursement::STATUS_DRAFT,
            'created_at' => now(),
        ]);
        $oldSubmitted = Reimbursement::factory()->for($member)->create([
            'status' => Reimbursement::STATUS_SUBMITTED,
            'submitted_at' => '2026-07-24 09:00:00',
            'created_at' => '2026-07-23 10:00:00',
        ]);

        $updatedBefore = $oldDraft->fresh()->updated_at->toDateTimeString();

        (require base_path(self::BACKFILL))->up();

        $oldDraft->refresh();
        $this->assertSame(Reimbursement::STATUS_LEGACY, $oldDraft->status);
        $this->assertSame(Reimbursement::LEGACY_STATUS_REMARK, $oldDraft->status_remarks);
        $this->assertSame($updatedBefore, $oldDraft->updated_at->toDateTimeString());

        $this->assertSame(Reimbursement::STATUS_DRAFT, $newDraft->fresh()->status);
        $this->assertSame(Reimbursement::STATUS_SUBMITTED, $oldSubmitted->fresh()->status);
    }

    public function test_the_backfill_can_be_rolled_back(): void
    {
        $oldDraft = Reimbursement::factory()->for(Member::factory()->create())->create([
            'status' => Reimbursement::STATUS_DRAFT,
            'created_at' => '2026-07-23 10:00:00',
        ]);

        $migration = require base_path(self::BACKFILL);
        $migration->up();
        $this->assertSame(Reimbursement::STATUS_LEGACY, $oldDraft->fresh()->status);

        $migration->down();

        $oldDraft->refresh();
        $this->assertSame(Reimbursement::STATUS_DRAFT, $oldDraft->status);
        $this->assertNull($oldDraft->status_remarks);
    }
}
