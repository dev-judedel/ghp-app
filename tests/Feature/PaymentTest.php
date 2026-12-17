<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Payment;
use App\Models\Reimbursement;
use App\Models\User;
use App\Services\BenefitAccrualService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function claim(string $status, float $amount = 1500, ?Member $member = null): Reimbursement
    {
        $member ??= Member::factory()->create();

        return Reimbursement::factory()->for($member)->create([
            'status' => $status,
            'or_amount' => $amount,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'payment_date' => now()->toDateString(),
            'amount' => 1500,
            'payment_method' => 'check',
            'payment_reference' => 'REF-1',
            'check_number' => 'CHK-1',
            'remarks' => 'Paid',
        ];
    }

    private function pay(User $user, Reimbursement $claim, array $payload = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)->post(
            route('members.payments.store', [$claim->member, $claim]),
            $this->payload($payload)
        );
    }

    // ---- Successful workflow -------------------------------------------

    public function test_finance_staff_can_pay_a_claim_that_is_queued_for_payment(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_FOR_PAYMENT);

        $this->pay($this->userWithRole(User::ROLE_FINANCE_STAFF), $claim)->assertRedirect();

        $claim->refresh();
        $this->assertSame(Reimbursement::STATUS_PAID, $claim->status);
        $this->assertNotNull($claim->paid_at);
        $this->assertDatabaseHas('payments', [
            'reimbursement_id' => $claim->id,
            'amount' => '1500.00',
            'payment_method' => 'check',
            'check_number' => 'CHK-1',
        ]);
    }

    public function test_an_approved_claim_can_be_paid_directly_without_an_error(): void
    {
        // Regression: approved -> paid is not a legal single transition, so
        // this used to throw and return a 500.
        $claim = $this->claim(Reimbursement::STATUS_APPROVED);

        $this->pay($this->userWithRole(User::ROLE_FINANCE_STAFF), $claim)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(Reimbursement::STATUS_PAID, $claim->fresh()->status);
        $this->assertSame(1, Payment::where('reimbursement_id', $claim->id)->count());
    }

    public function test_the_payment_records_who_processed_it(): void
    {
        $finance = $this->userWithRole(User::ROLE_FINANCE_STAFF);
        $claim = $this->claim(Reimbursement::STATUS_FOR_PAYMENT);

        $this->pay($finance, $claim);

        $this->assertSame($finance->id, Payment::firstOrFail()->processed_by);
    }

    public function test_a_partial_payment_below_the_claim_amount_is_accepted(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_FOR_PAYMENT, 1500);

        $this->pay($this->userWithRole(User::ROLE_FINANCE_STAFF), $claim, ['amount' => 1000])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payments', ['reimbursement_id' => $claim->id, 'amount' => '1000.00']);
    }

    // ---- Financial safety ----------------------------------------------

    public function test_claims_that_are_not_approved_cannot_be_paid(): void
    {
        foreach ([
            Reimbursement::STATUS_DRAFT,
            Reimbursement::STATUS_SUBMITTED,
            Reimbursement::STATUS_UNDER_REVIEW,
            Reimbursement::STATUS_REJECTED,
        ] as $status) {
            $claim = $this->claim($status);

            $this->pay($this->userWithRole(User::ROLE_FINANCE_STAFF), $claim);

            $this->assertSame($status, $claim->fresh()->status, "A {$status} claim changed status.");
            $this->assertDatabaseMissing('payments', ['reimbursement_id' => $claim->id]);
        }
    }

    public function test_a_claim_cannot_be_paid_twice(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_FOR_PAYMENT);
        $finance = $this->userWithRole(User::ROLE_FINANCE_STAFF);

        $this->pay($finance, $claim);
        $this->pay($finance, $claim);

        $this->assertSame(1, Payment::where('reimbursement_id', $claim->id)->count());
    }

    public function test_payment_cannot_exceed_the_reimbursement_amount(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_FOR_PAYMENT, 1500);

        $this->pay($this->userWithRole(User::ROLE_FINANCE_STAFF), $claim, ['amount' => 1500.01])
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseMissing('payments', ['reimbursement_id' => $claim->id]);
        $this->assertSame(Reimbursement::STATUS_FOR_PAYMENT, $claim->fresh()->status);
    }

    public function test_a_voided_claim_cannot_be_paid(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_FOR_PAYMENT);
        $claim->void('Entered in error');

        $this->pay($this->userWithRole(User::ROLE_FINANCE_STAFF), $claim);

        $this->assertDatabaseMissing('payments', ['reimbursement_id' => $claim->id]);
        $this->assertNotSame(Reimbursement::STATUS_PAID, $claim->fresh()->status);
    }

    public function test_a_claim_cannot_be_paid_through_another_members_url(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_FOR_PAYMENT);
        $otherMember = Member::factory()->create();

        $this->actingAs($this->userWithRole(User::ROLE_FINANCE_STAFF))
            ->post(route('members.payments.store', [$otherMember, $claim]), $this->payload())
            ->assertSessionHasErrors('status');

        $this->assertDatabaseMissing('payments', ['reimbursement_id' => $claim->id]);
    }

    public function test_paying_does_not_change_the_fund_balance_calculation(): void
    {
        $member = Member::factory()->create();
        $claim = $this->claim(Reimbursement::STATUS_FOR_PAYMENT, 1500, $member);
        $service = app(BenefitAccrualService::class);

        $before = $service->calculate($member->fresh()->load('dependents'));
        $this->pay($this->userWithRole(User::ROLE_FINANCE_STAFF), $claim);
        $after = $service->calculate($member->fresh()->load('dependents'));

        $this->assertEquals($before['used'], $after['used']);
        $this->assertEquals($before['available'], $after['available']);
    }

    // ---- Validation ----------------------------------------------------

    public function test_required_payment_fields_are_validated(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_FOR_PAYMENT);
        $finance = $this->userWithRole(User::ROLE_FINANCE_STAFF);

        $this->actingAs($finance)
            ->post(route('members.payments.store', [$claim->member, $claim]), [])
            ->assertSessionHasErrors(['payment_date', 'amount', 'payment_method']);

        $this->pay($finance, $claim, ['amount' => 0])->assertSessionHasErrors('amount');
        $this->pay($finance, $claim, ['amount' => -5])->assertSessionHasErrors('amount');
        $this->pay($finance, $claim, ['payment_method' => 'barter'])->assertSessionHasErrors('payment_method');
        $this->pay($finance, $claim, ['payment_date' => 'not-a-date'])->assertSessionHasErrors('payment_date');

        $this->assertDatabaseMissing('payments', ['reimbursement_id' => $claim->id]);
    }

    // ---- Authorization -------------------------------------------------

    public function test_administrator_can_record_a_payment(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_FOR_PAYMENT);

        $this->pay($this->userWithRole(User::ROLE_ADMINISTRATOR), $claim)->assertRedirect();

        $this->assertDatabaseHas('payments', ['reimbursement_id' => $claim->id]);
    }

    public function test_other_roles_cannot_record_a_payment(): void
    {
        foreach ([User::ROLE_CLAIMS_STAFF, User::ROLE_RECORDS_STAFF, User::ROLE_VIEWER_MANAGEMENT] as $role) {
            $claim = $this->claim(Reimbursement::STATUS_FOR_PAYMENT);

            $this->pay($this->userWithRole($role), $claim)->assertForbidden();

            $this->assertDatabaseMissing('payments', ['reimbursement_id' => $claim->id]);
            $this->assertSame(Reimbursement::STATUS_FOR_PAYMENT, $claim->fresh()->status);
        }
    }

    public function test_guests_cannot_record_a_payment(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_FOR_PAYMENT);

        $this->post(route('members.payments.store', [$claim->member, $claim]), $this->payload())
            ->assertRedirect(route('login'));
    }

    public function test_only_finance_can_queue_a_claim_for_payment(): void
    {
        $claim = $this->claim(Reimbursement::STATUS_APPROVED);

        $this->actingAs($this->userWithRole(User::ROLE_CLAIMS_STAFF))
            ->post(route('members.reimbursements.for-payment', [$claim->member, $claim]))
            ->assertForbidden();

        $this->actingAs($this->userWithRole(User::ROLE_FINANCE_STAFF))
            ->post(route('members.reimbursements.for-payment', [$claim->member, $claim]))
            ->assertRedirect();

        $this->assertSame(Reimbursement::STATUS_FOR_PAYMENT, $claim->fresh()->status);
    }

    // ---- Audit log -----------------------------------------------------

    public function test_a_payment_is_written_to_the_activity_log(): void
    {
        $finance = $this->userWithRole(User::ROLE_FINANCE_STAFF);
        $claim = $this->claim(Reimbursement::STATUS_FOR_PAYMENT);

        $this->pay($finance, $claim);

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'payment',
            'subject_type' => Payment::class,
            'causer_id' => $finance->id,
        ]);
    }

    // ---- UI ------------------------------------------------------------

    public function test_the_member_page_shows_claim_status_and_payment_controls_to_finance(): void
    {
        $member = Member::factory()->create();
        $claim = $this->claim(Reimbursement::STATUS_APPROVED, 1500, $member);

        $this->actingAs($this->userWithRole(User::ROLE_FINANCE_STAFF))
            ->get(route('members.show', $member))
            ->assertOk()
            ->assertSee('Claim status')
            ->assertSee('Approved')
            ->assertSee('Queue for payment')
            ->assertSee(route('members.payments.create', [$member, $claim]));
    }

    public function test_the_member_page_hides_payment_controls_from_claims_staff(): void
    {
        $member = Member::factory()->create();
        $this->claim(Reimbursement::STATUS_APPROVED, 1500, $member);

        $this->actingAs($this->userWithRole(User::ROLE_CLAIMS_STAFF))
            ->get(route('members.show', $member))
            ->assertOk()
            ->assertSee('Approved')
            ->assertDontSee('Record payment')
            ->assertDontSee('Queue for payment');
    }

    public function test_a_paid_claim_shows_its_payment_details(): void
    {
        $member = Member::factory()->create();
        $claim = $this->claim(Reimbursement::STATUS_FOR_PAYMENT, 1500, $member);
        $finance = $this->userWithRole(User::ROLE_FINANCE_STAFF);
        $this->pay($finance, $claim, ['check_number' => 'CHK-7788']);

        $this->actingAs($finance)
            ->get(route('members.show', $member))
            ->assertOk()
            ->assertSee('Paid')
            ->assertSee('CHK-7788')
            ->assertDontSee(route('members.payments.create', [$member, $claim]));
    }
}
