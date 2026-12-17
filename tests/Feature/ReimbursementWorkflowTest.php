<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReimbursementWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);
    }

    public function test_a_reimbursement_can_progress_through_the_claim_workflow(): void
    {
        $member = Member::factory()->create();
        $claim = Reimbursement::factory()->for($member)->create([
            'status' => Reimbursement::STATUS_DRAFT,
            'or_amount' => 1500,
        ]);

        $this->actingAs($this->admin())
            ->post(route('members.reimbursements.submit', [$member, $claim]))
            ->assertRedirect();

        $this->assertSame(Reimbursement::STATUS_SUBMITTED, $claim->fresh()->status);

        $this->actingAs($this->admin())
            ->post(route('members.reimbursements.review', [$member, $claim]), ['remarks' => 'Waiting on OR validation'])
            ->assertRedirect();

        $this->assertSame(Reimbursement::STATUS_UNDER_REVIEW, $claim->fresh()->status);

        $this->actingAs($this->admin())
            ->post(route('members.reimbursements.approve', [$member, $claim]), ['remarks' => 'Approved after validation'])
            ->assertRedirect();

        $this->assertSame(Reimbursement::STATUS_APPROVED, $claim->fresh()->status);

        $this->actingAs($this->admin())
            ->post(route('members.reimbursements.for-payment', [$member, $claim]), ['remarks' => 'Ready for disbursement'])
            ->assertRedirect();

        $this->assertSame(Reimbursement::STATUS_FOR_PAYMENT, $claim->fresh()->status);

        $this->actingAs($this->admin())
            ->post(route('members.payments.store', [$member, $claim]), [
                'payment_date' => now()->toDateString(),
                'amount' => 1500,
                'payment_method' => 'check',
                'payment_reference' => 'CHK-1001',
                'check_number' => 'CHK-1001',
                'remarks' => 'Paid via check',
            ])
            ->assertRedirect();

        $this->assertSame(Reimbursement::STATUS_PAID, $claim->fresh()->status);
        $this->assertDatabaseHas('payments', ['reimbursement_id' => $claim->id, 'amount' => '1500.00']);
    }

    public function test_invalid_workflow_transitions_are_rejected(): void
    {
        $member = Member::factory()->create();
        $claim = Reimbursement::factory()->for($member)->create([
            'status' => Reimbursement::STATUS_DRAFT,
        ]);

        $response = $this->actingAs($this->admin())
            ->post(route('members.reimbursements.approve', [$member, $claim]));

        $response->assertSessionHasErrors('status');
        $this->assertSame(Reimbursement::STATUS_DRAFT, $claim->fresh()->status);
    }
}
