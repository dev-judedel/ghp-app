<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Reimbursement;
use App\Models\User;
use App\Notifications\ClaimStatusUpdated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ClaimNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
            'is_active' => true,
        ]);
    }

    private function claimsStaff(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_CLAIMS_STAFF,
            'is_active' => true,
        ]);
    }

    private function financeStaff(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_FINANCE_STAFF,
            'is_active' => true,
        ]);
    }

    private function draftClaim(Member $member, array $overrides = []): Reimbursement
    {
        return Reimbursement::factory()->for($member)->create($overrides + [
            'status' => Reimbursement::STATUS_DRAFT,
        ]);
    }

    public function test_claim_status_updates_generate_role_based_email_notifications(): void
    {
        Notification::fake();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member, ['or_amount' => 1200]);

        $admin = $this->admin();
        $otherAdmin = $this->admin();
        $claimsStaff = $this->claimsStaff();
        $financeStaff = $this->financeStaff();
        $inactiveClaimsStaff = User::factory()->create([
            'role' => User::ROLE_CLAIMS_STAFF,
            'is_active' => false,
        ]);

        $this->actingAs($admin)
            ->post(route('members.reimbursements.submit', [$member, $claim]))
            ->assertRedirect();

        Notification::assertSentTo($otherAdmin, ClaimStatusUpdated::class, function ($notification, $channels) use ($claim) {
            return $notification->reimbursement->is($claim)
                && $notification->event === Reimbursement::STATUS_SUBMITTED
                && in_array('mail', $channels, true);
        });

        Notification::assertSentTo($claimsStaff, ClaimStatusUpdated::class, function ($notification, $channels) use ($claim) {
            return $notification->reimbursement->is($claim)
                && $notification->event === Reimbursement::STATUS_SUBMITTED
                && in_array('mail', $channels, true);
        });

        // The user who performed the action is not emailed about it.
        Notification::assertNotSentTo($admin, ClaimStatusUpdated::class);
        Notification::assertNotSentTo($financeStaff, ClaimStatusUpdated::class);
        Notification::assertNotSentTo($inactiveClaimsStaff, ClaimStatusUpdated::class);
    }

    public function test_the_user_who_performed_the_action_is_excluded_even_when_they_are_the_only_recipient(): void
    {
        Notification::fake();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('members.reimbursements.submit', [$member, $claim]))
            ->assertRedirect();

        Notification::assertNothingSent();
    }

    public function test_a_claims_staff_actor_is_not_emailed_but_other_claims_staff_are(): void
    {
        Notification::fake();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member);
        $actor = $this->claimsStaff();
        $otherClaimsStaff = $this->claimsStaff();
        $admin = $this->admin();

        $this->actingAs($actor)
            ->post(route('members.reimbursements.submit', [$member, $claim]))
            ->assertRedirect();

        Notification::assertNotSentTo($actor, ClaimStatusUpdated::class);
        Notification::assertSentTo($otherClaimsStaff, ClaimStatusUpdated::class);
        Notification::assertSentTo($admin, ClaimStatusUpdated::class);
    }

    public function test_duplicate_submission_does_not_queue_a_second_notification(): void
    {
        Notification::fake();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member);
        $actor = $this->admin();
        $recipient = $this->claimsStaff();

        $this->actingAs($actor)
            ->post(route('members.reimbursements.submit', [$member, $claim]))
            ->assertRedirect();
        $this->post(route('members.reimbursements.submit', [$member, $claim]))
            ->assertSessionHasErrors('status');

        Notification::assertSentToTimes($recipient, ClaimStatusUpdated::class, 1);
        Notification::assertCount(1);
    }

    public function test_claim_rejection_and_void_notifications_are_sent_to_the_correct_roles(): void
    {
        Notification::fake();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member, ['or_amount' => 750]);

        $admin = $this->admin();
        $otherAdmin = $this->admin();
        $claimsStaff = $this->claimsStaff();
        $financeStaff = $this->financeStaff();

        $this->actingAs($admin)
            ->post(route('members.reimbursements.submit', [$member, $claim]))
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('members.reimbursements.review', [$member, $claim]), ['remarks' => 'Under review'])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('members.reimbursements.reject', [$member, $claim]), ['reason' => 'Not covered'])
            ->assertRedirect();

        Notification::assertSentTo($otherAdmin, ClaimStatusUpdated::class, function ($notification) {
            return $notification->event === Reimbursement::STATUS_REJECTED;
        });

        Notification::assertSentTo($claimsStaff, ClaimStatusUpdated::class, function ($notification) {
            return $notification->event === Reimbursement::STATUS_REJECTED;
        });

        Notification::assertNotSentTo($financeStaff, ClaimStatusUpdated::class, function ($notification) {
            return $notification->event === Reimbursement::STATUS_REJECTED;
        });

        $this->actingAs($admin)
            ->post(route('members.reimbursements.void', [$member, $claim]), ['reason' => 'Wrong OR'])
            ->assertRedirect();

        Notification::assertSentTo($otherAdmin, ClaimStatusUpdated::class, function ($notification) {
            return $notification->event === 'voided';
        });

        Notification::assertSentTo($claimsStaff, ClaimStatusUpdated::class, function ($notification) {
            return $notification->event === 'voided';
        });

        Notification::assertNotSentTo($admin, ClaimStatusUpdated::class);
    }

    public function test_review_approval_and_for_payment_notifications_use_the_correct_roles(): void
    {
        Notification::fake();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member);
        $admin = $this->admin();
        $otherAdmin = $this->admin();
        $claimsStaff = $this->claimsStaff();
        $financeStaff = $this->financeStaff();

        $this->actingAs($admin)
            ->post(route('members.reimbursements.submit', [$member, $claim]))
            ->assertRedirect();
        $this->post(route('members.reimbursements.review', [$member, $claim]))
            ->assertRedirect();
        $this->post(route('members.reimbursements.approve', [$member, $claim]))
            ->assertRedirect();
        $this->post(route('members.reimbursements.for-payment', [$member, $claim]))
            ->assertRedirect();

        // The acting admin is never emailed; the other admin gets all four.
        Notification::assertNotSentTo($admin, ClaimStatusUpdated::class);
        Notification::assertSentToTimes($otherAdmin, ClaimStatusUpdated::class, 4);
        Notification::assertSentTo($otherAdmin, ClaimStatusUpdated::class, fn ($notification) => $notification->event === Reimbursement::STATUS_UNDER_REVIEW);
        Notification::assertSentTo($otherAdmin, ClaimStatusUpdated::class, fn ($notification) => $notification->event === Reimbursement::STATUS_APPROVED);
        Notification::assertSentTo($otherAdmin, ClaimStatusUpdated::class, fn ($notification) => $notification->event === Reimbursement::STATUS_FOR_PAYMENT);
        Notification::assertSentToTimes($claimsStaff, ClaimStatusUpdated::class, 2);
        Notification::assertSentTo($claimsStaff, ClaimStatusUpdated::class, function ($notification) {
            return $notification->event === Reimbursement::STATUS_UNDER_REVIEW;
        });
        Notification::assertNotSentTo($claimsStaff, ClaimStatusUpdated::class, function ($notification) {
            return in_array($notification->event, [
                Reimbursement::STATUS_APPROVED,
                Reimbursement::STATUS_FOR_PAYMENT,
            ], true);
        });
        Notification::assertSentToTimes($financeStaff, ClaimStatusUpdated::class, 2);
        Notification::assertSentTo($financeStaff, ClaimStatusUpdated::class, function ($notification) {
            return in_array($notification->event, [
                Reimbursement::STATUS_APPROVED,
                Reimbursement::STATUS_FOR_PAYMENT,
            ], true);
        });
        Notification::assertNotSentTo($financeStaff, ClaimStatusUpdated::class, function ($notification) {
            return $notification->event === Reimbursement::STATUS_UNDER_REVIEW;
        });
    }

    public function test_paid_notification_is_sent_to_administrators_and_other_finance_staff_but_not_the_payer(): void
    {
        Notification::fake();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member, [
            'status' => Reimbursement::STATUS_FOR_PAYMENT,
            'or_amount' => 750,
        ]);
        $admin = $this->admin();
        $claimsStaff = $this->claimsStaff();
        $financeStaff = $this->financeStaff();
        $otherFinanceStaff = $this->financeStaff();

        $this->actingAs($financeStaff)
            ->post(route('members.payments.store', [$member, $claim]), [
                'payment_date' => now()->toDateString(),
                'amount' => 750,
                'payment_method' => 'check',
            ])
            ->assertRedirect();

        Notification::assertSentTo($admin, ClaimStatusUpdated::class, function ($notification) {
            return $notification->event === Reimbursement::STATUS_PAID;
        });
        Notification::assertSentTo($otherFinanceStaff, ClaimStatusUpdated::class, function ($notification) {
            return $notification->event === Reimbursement::STATUS_PAID;
        });
        Notification::assertNotSentTo($financeStaff, ClaimStatusUpdated::class);
        Notification::assertNotSentTo($claimsStaff, ClaimStatusUpdated::class);
    }

    public function test_unvoid_notifies_administrators_and_claims_staff_except_the_actor(): void
    {
        Notification::fake();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member, [
            'is_voided' => true,
            'voided_at' => now(),
            'voided_reason' => 'Wrong OR',
        ]);

        $admin = $this->admin();
        $otherAdmin = $this->admin();
        $claimsStaff = $this->claimsStaff();
        $financeStaff = $this->financeStaff();
        $inactiveClaimsStaff = User::factory()->create([
            'role' => User::ROLE_CLAIMS_STAFF,
            'is_active' => false,
        ]);

        $this->actingAs($admin)
            ->post(route('members.reimbursements.unvoid', [$member, $claim]))
            ->assertRedirect();

        $this->assertFalse($claim->fresh()->is_voided);

        Notification::assertSentTo($otherAdmin, ClaimStatusUpdated::class, function ($notification, $channels) use ($claim) {
            return $notification->reimbursement->is($claim)
                && $notification->event === 'unvoided'
                && in_array('mail', $channels, true);
        });
        Notification::assertSentTo($claimsStaff, ClaimStatusUpdated::class, fn ($notification) => $notification->event === 'unvoided');
        Notification::assertNotSentTo($admin, ClaimStatusUpdated::class);
        Notification::assertNotSentTo($financeStaff, ClaimStatusUpdated::class);
        Notification::assertNotSentTo($inactiveClaimsStaff, ClaimStatusUpdated::class);
    }

    public function test_unvoiding_a_claim_that_is_not_voided_sends_nothing(): void
    {
        Notification::fake();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member);
        $this->claimsStaff();
        $this->admin();

        $this->actingAs($this->admin())
            ->post(route('members.reimbursements.unvoid', [$member, $claim]))
            ->assertRedirect();

        Notification::assertNothingSent();
    }

    public function test_the_note_entered_at_each_step_is_passed_to_the_notification(): void
    {
        Notification::fake();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member);
        $admin = $this->admin();
        $claimsStaff = $this->claimsStaff();
        $financeStaff = $this->financeStaff();

        $this->actingAs($admin)
            ->post(route('members.reimbursements.submit', [$member, $claim]), ['remarks' => 'All receipts attached'])
            ->assertRedirect();
        $this->post(route('members.reimbursements.review', [$member, $claim]), ['remarks' => 'Checking hospital bill'])
            ->assertRedirect();
        $this->post(route('members.reimbursements.approve', [$member, $claim]), ['remarks' => 'Within coverage'])
            ->assertRedirect();
        $this->post(route('members.reimbursements.for-payment', [$member, $claim]), ['remarks' => 'Release on Friday'])
            ->assertRedirect();

        Notification::assertSentTo($claimsStaff, ClaimStatusUpdated::class, fn ($n) => $n->event === Reimbursement::STATUS_SUBMITTED && $n->note === 'All receipts attached');
        Notification::assertSentTo($claimsStaff, ClaimStatusUpdated::class, fn ($n) => $n->event === Reimbursement::STATUS_UNDER_REVIEW && $n->note === 'Checking hospital bill');
        Notification::assertSentTo($financeStaff, ClaimStatusUpdated::class, fn ($n) => $n->event === Reimbursement::STATUS_APPROVED && $n->note === 'Within coverage');
        Notification::assertSentTo($financeStaff, ClaimStatusUpdated::class, fn ($n) => $n->event === Reimbursement::STATUS_FOR_PAYMENT && $n->note === 'Release on Friday');
    }

    public function test_rejection_and_void_reasons_are_passed_to_the_notification(): void
    {
        Notification::fake();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member);
        $admin = $this->admin();
        $claimsStaff = $this->claimsStaff();

        $this->actingAs($admin)
            ->post(route('members.reimbursements.submit', [$member, $claim]))
            ->assertRedirect();
        $this->post(route('members.reimbursements.review', [$member, $claim]))
            ->assertRedirect();
        $this->post(route('members.reimbursements.reject', [$member, $claim]), ['reason' => 'Not covered'])
            ->assertRedirect();
        $this->post(route('members.reimbursements.void', [$member, $claim]), ['reason' => 'Wrong OR'])
            ->assertRedirect();

        Notification::assertSentTo($claimsStaff, ClaimStatusUpdated::class, fn ($n) => $n->event === Reimbursement::STATUS_REJECTED && $n->note === 'Not covered' && $n->noteText() === 'Not covered');
        Notification::assertSentTo($claimsStaff, ClaimStatusUpdated::class, fn ($n) => $n->event === 'voided' && $n->note === 'Wrong OR' && $n->noteText() === 'Wrong OR');
    }

    public function test_a_step_without_a_note_falls_back_to_the_default_text(): void
    {
        Notification::fake();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member);
        $claimsStaff = $this->claimsStaff();

        $this->actingAs($this->admin())
            ->post(route('members.reimbursements.submit', [$member, $claim]))
            ->assertRedirect();

        Notification::assertSentTo($claimsStaff, ClaimStatusUpdated::class, function ($n) {
            return $n->note === null && $n->noteText() === 'No additional note was provided.';
        });
    }

    public function test_payment_remarks_are_passed_to_the_paid_notification(): void
    {
        Notification::fake();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member, [
            'status' => Reimbursement::STATUS_FOR_PAYMENT,
            'or_amount' => 750,
        ]);
        $admin = $this->admin();

        $this->actingAs($this->financeStaff())
            ->post(route('members.payments.store', [$member, $claim]), [
                'payment_date' => now()->toDateString(),
                'amount' => 750,
                'payment_method' => 'check',
                'remarks' => 'Check released to member',
            ])
            ->assertRedirect();

        Notification::assertSentTo($admin, ClaimStatusUpdated::class, function ($n) {
            return $n->event === Reimbursement::STATUS_PAID && $n->note === 'Check released to member';
        });
    }

    public function test_a_payment_without_remarks_does_not_email_the_internal_default_remark(): void
    {
        Notification::fake();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member, [
            'status' => Reimbursement::STATUS_FOR_PAYMENT,
            'or_amount' => 750,
        ]);
        $admin = $this->admin();

        $this->actingAs($this->financeStaff())
            ->post(route('members.payments.store', [$member, $claim]), [
                'payment_date' => now()->toDateString(),
                'amount' => 750,
                'payment_method' => 'check',
            ])
            ->assertRedirect();

        Notification::assertSentTo($admin, ClaimStatusUpdated::class, function ($n) {
            return $n->event === Reimbursement::STATUS_PAID
                && $n->note === null
                && $n->noteText() === 'No additional note was provided.';
        });
    }

    public function test_claim_notification_with_a_note_survives_serialization(): void
    {
        $member = Member::factory()->create();
        $claim = $this->draftClaim($member);
        $actor = $this->admin();
        $recipient = $this->claimsStaff();
        $notification = new ClaimStatusUpdated(
            $claim,
            Reimbursement::STATUS_SUBMITTED,
            $actor,
            'Example note'
        );

        $restored = unserialize(serialize($notification));

        $this->assertSame('Example note', $restored->note);
        $this->assertSame('Example note', $restored->noteText());
        $this->assertStringContainsString('Example note', $restored->toMail($recipient)->render());
    }

    public function test_claim_notification_without_a_note_survives_serialization_and_renders(): void
    {
        $member = Member::factory()->create();
        $claim = $this->draftClaim($member);
        $actor = $this->admin();
        $recipient = $this->claimsStaff();
        $notification = new ClaimStatusUpdated(
            $claim,
            Reimbursement::STATUS_SUBMITTED,
            $actor,
            null
        );

        $restored = unserialize(serialize($notification));
        $noteProperty = new \ReflectionProperty(ClaimStatusUpdated::class, 'note');

        $this->assertTrue($noteProperty->isInitialized($restored));
        $this->assertNull($restored->note);
        $this->assertSame('No additional note was provided.', $restored->noteText());
        $this->assertStringContainsString(
            'No additional note was provided.',
            $restored->toMail($recipient)->render()
        );
    }

    public function test_claim_notification_restores_null_note_when_legacy_payload_omits_it(): void
    {
        $member = Member::factory()->create();
        $claim = $this->draftClaim($member);
        $actor = $this->admin();
        $recipient = $this->claimsStaff();
        $notification = new ClaimStatusUpdated(
            $claim,
            Reimbursement::STATUS_SUBMITTED,
            $actor
        );
        $payload = $notification->__serialize();
        unset($payload['note']);

        $restored = (new \ReflectionClass(ClaimStatusUpdated::class))
            ->newInstanceWithoutConstructor();
        $restored->__unserialize($payload);

        $this->assertTrue((new \ReflectionProperty(ClaimStatusUpdated::class, 'note'))->isInitialized($restored));
        $this->assertNull($restored->note);
        $this->assertStringContainsString(
            'No additional note was provided.',
            $restored->toMail($recipient)->render()
        );
    }

    public function test_queued_notification_with_no_note_can_be_restored_and_processed(): void
    {
        config(['mail.default' => 'array']);
        app('mail.manager')->purge();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member);
        $actor = $this->admin();
        $recipient = $this->claimsStaff();
        $notification = new ClaimStatusUpdated(
            $claim,
            Reimbursement::STATUS_SUBMITTED,
            $actor,
            null
        );
        $queuedNotification = new SendQueuedNotifications($recipient, $notification, ['mail']);
        $restoredJob = unserialize(serialize($queuedNotification));

        $this->assertNull($restoredJob->notification->note);

        $restoredJob->handle(app(ChannelManager::class));
    }

    public function test_claim_status_notifications_are_dispatched_to_the_queue(): void
    {
        Queue::fake();

        $member = Member::factory()->create();
        $claim = $this->draftClaim($member);
        $admin = $this->admin();
        $claimsStaff = $this->claimsStaff();

        $this->actingAs($admin)
            ->post(route('members.reimbursements.submit', [$member, $claim]))
            ->assertRedirect();

        Queue::assertPushed(SendQueuedNotifications::class, function ($job) use ($admin, $claimsStaff) {
            return $job->notification instanceof ClaimStatusUpdated
                && $job->notification->event === Reimbursement::STATUS_SUBMITTED
                && $job->notifiables->contains(fn ($user) => $user->is($claimsStaff))
                && ! $job->notifiables->contains(fn ($user) => $user->is($admin));
        });
    }

    public function test_recipients_for_event_excludes_only_the_given_actor(): void
    {
        $admin = $this->admin();
        $otherAdmin = $this->admin();
        $claimsStaff = $this->claimsStaff();

        $withoutActor = ClaimStatusUpdated::recipientsForEvent(Reimbursement::STATUS_SUBMITTED);
        $withActor = ClaimStatusUpdated::recipientsForEvent(Reimbursement::STATUS_SUBMITTED, $admin);

        $this->assertEqualsCanonicalizing(
            [$admin->id, $otherAdmin->id, $claimsStaff->id],
            $withoutActor->pluck('id')->all()
        );
        $this->assertEqualsCanonicalizing(
            [$otherAdmin->id, $claimsStaff->id],
            $withActor->pluck('id')->all()
        );
    }

    public function test_recipients_exclude_inactive_users_wrong_roles_and_invalid_email_addresses(): void
    {
        $admin = $this->admin();
        $validClaimsStaff = $this->claimsStaff();
        $invalidEmailClaimsStaff = $this->claimsStaff();
        $invalidEmailClaimsStaff->forceFill(['email' => 'not-an-email'])->save();
        $inactiveClaimsStaff = User::factory()->create([
            'role' => User::ROLE_CLAIMS_STAFF,
            'is_active' => false,
        ]);
        $financeStaff = $this->financeStaff();

        $recipients = ClaimStatusUpdated::recipientsForEvent(
            Reimbursement::STATUS_SUBMITTED,
            $admin
        );

        $this->assertEqualsCanonicalizing(
            [$validClaimsStaff->id],
            $recipients->pluck('id')->all()
        );
        $this->assertNotContains($invalidEmailClaimsStaff->id, $recipients->pluck('id'));
        $this->assertNotContains($inactiveClaimsStaff->id, $recipients->pluck('id'));
        $this->assertNotContains($financeStaff->id, $recipients->pluck('id'));
    }

    public function test_notification_email_contains_claim_context_note_and_link(): void
    {
        Notification::fake();

        $member = Member::factory()->create(['first_name' => 'John', 'last_name' => 'Doe']);
        $claim = $this->draftClaim($member, [
            'or_no' => 'OR-12345',
            'or_amount' => 2500,
        ]);
        $admin = $this->admin();
        $otherAdmin = $this->admin();

        $this->actingAs($admin)
            ->post(route('members.reimbursements.submit', [$member, $claim]), ['remarks' => 'Receipts complete'])
            ->assertRedirect();

        Notification::assertSentTo($otherAdmin, ClaimStatusUpdated::class);

        $notification = new ClaimStatusUpdated($claim, Reimbursement::STATUS_SUBMITTED, $admin, 'Receipts complete');
        $mail = $notification->toMail($otherAdmin);
        $html = $mail->render();

        $this->assertStringContainsString('Submitted', (string) $mail->subject);
        $this->assertStringContainsString($member->full_name, $html);
        $this->assertStringContainsString('OR-12345', $html);
        $this->assertStringContainsString('2,500.00', $html);
        $this->assertStringContainsString('Receipts complete', $html);
    }

    public function test_unvoid_email_is_labelled_un_voided(): void
    {
        $member = Member::factory()->create();
        $claim = $this->draftClaim($member, ['or_no' => 'OR-777', 'or_amount' => 100]);
        $admin = $this->admin();

        $notification = new ClaimStatusUpdated($claim, 'unvoided', $admin);
        $mail = $notification->toMail($admin);

        $this->assertSame('GHP claim update: Un-voided', $mail->subject);
        $this->assertStringContainsString('Un-voided', $mail->render());
    }
}
