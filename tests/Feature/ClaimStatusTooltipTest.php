<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * The claim status badge explains itself on hover (components/claim-status),
 * replacing the old "What do the claim statuses mean?" help panel. UI only:
 * nothing here touches workflow, permissions or data.
 */
class ClaimStatusTooltipTest extends TestCase
{
    use RefreshDatabase;

    private function render(string $status): string
    {
        return Blade::render('<x-claim-status :status="$status" />', ['status' => $status]);
    }

    public function test_every_claim_status_badge_has_a_tooltip_explanation(): void
    {
        $expected = [
            Reimbursement::STATUS_DRAFT => ['Draft', 'not yet submitted'],
            Reimbursement::STATUS_SUBMITTED => ['Submitted', 'start the review'],
            Reimbursement::STATUS_UNDER_REVIEW => ['Under Review', 'approved or rejected'],
            Reimbursement::STATUS_APPROVED => ['Approved', 'Finance Staff can now queue it'],
            Reimbursement::STATUS_REJECTED => ['Rejected', 'Sent back with a reason'],
            Reimbursement::STATUS_FOR_PAYMENT => ['For Payment', 'Queued for Finance Staff to pay out'],
            Reimbursement::STATUS_PAID => ['Paid', 'Payment has been recorded'],
            Reimbursement::STATUS_LEGACY => ['Imported', 'before this workflow existed'],
            'voided' => ['Voided', 'Cancelled'],
        ];

        foreach ($expected as $status => [$label, $phrase]) {
            $html = $this->render($status);

            $this->assertStringContainsString('data-status-tip="', $html, "{$status} badge has no tooltip text");
            $this->assertStringContainsString($phrase, $html, "{$status} tooltip does not explain the status");
            $this->assertStringContainsString('>'.$label.'</span>', $html, "{$status} badge lost its visible label");
            $this->assertStringContainsString('tabindex="0"', $html, "{$status} badge is not keyboard focusable");
            $this->assertStringContainsString('aria-describedby="claim-status-tip-', $html, "{$status} badge is not described for screen readers");
        }
    }

    public function test_an_unknown_status_still_renders_a_plain_badge_without_a_tooltip(): void
    {
        $html = $this->render('something_else');

        $this->assertStringContainsString('Unknown', $html);
        // The shared script mentions the attribute name, so look for it as set on a badge.
        $this->assertStringNotContainsString('data-status-tip="', $html);
        $this->assertStringNotContainsString('tabindex="0"', $html);
    }

    public function test_the_member_page_no_longer_has_the_status_qa_but_keeps_the_badges(): void
    {
        $member = Member::factory()->create();
        Reimbursement::factory()->for($member)->create(['status' => Reimbursement::STATUS_SUBMITTED, 'or_amount' => 500]);
        Reimbursement::factory()->for($member)->create(['status' => Reimbursement::STATUS_PAID, 'or_amount' => 700, 'is_voided' => true]);

        $user = User::factory()->create(['role' => User::ROLE_CLAIMS_STAFF, 'is_active' => true]);

        $this->actingAs($user)
            ->get(route('members.show', $member))
            ->assertOk()
            ->assertDontSee('What do the claim statuses mean?')
            ->assertDontSee('status-help', false)
            ->assertSee('Submitted')
            ->assertSee('Voided')
            ->assertSee('badge-has-tip', false)
            ->assertSee('data-status-tip=', false);
    }

    public function test_the_dashboard_work_queue_badges_also_explain_themselves(): void
    {
        Reimbursement::factory()->for(Member::factory()->create())->create([
            'status' => Reimbursement::STATUS_SUBMITTED,
            'or_amount' => 500,
        ]);

        $user = User::factory()->create(['role' => User::ROLE_CLAIMS_STAFF, 'is_active' => true]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-status-tip=', false);
    }
}
