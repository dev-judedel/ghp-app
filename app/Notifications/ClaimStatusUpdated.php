<?php

namespace App\Notifications;

use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class ClaimStatusUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Reimbursement $reimbursement,
        public string $event,
        public ?User $actor = null,
        // The note entered at THIS step (remarks, rejection reason, void reason).
        // Passed in explicitly because the claim's own columns carry old values
        // forward (status_remarks persists between steps and reject_reason is
        // kept after a resubmit), and because a queued notification re-reads the
        // claim later, when it may already have moved on.
        public ?string $note = null,
    ) {}

    public function __unserialize(array $values)
    {
        parent::__unserialize($values);

        // Older queued payloads may not contain this property.
        if (! isset($this->note)) {
            $this->note = null;
        }
    }

    /**
     * Active staff who should hear about $event, chosen by role. The user who
     * performed the action ($actor) is left out: they already know, so only
     * the other eligible staff are emailed.
     */
    public static function recipientsForEvent(string $event, ?User $actor = null): \Illuminate\Support\Collection
    {
        $roleSet = match ($event) {
            Reimbursement::STATUS_SUBMITTED,
            Reimbursement::STATUS_UNDER_REVIEW,
            Reimbursement::STATUS_REJECTED,
            'voided',
            'unvoided' => [User::ROLE_ADMINISTRATOR, User::ROLE_CLAIMS_STAFF],
            Reimbursement::STATUS_APPROVED,
            Reimbursement::STATUS_FOR_PAYMENT,
            Reimbursement::STATUS_PAID => [User::ROLE_ADMINISTRATOR, User::ROLE_FINANCE_STAFF],
            default => [User::ROLE_ADMINISTRATOR],
        };

        return User::query()
            ->whereIn('role', $roleSet)
            ->where('is_active', true)
            ->when($actor, fn ($query) => $query->whereKeyNot($actor->getKey()))
            ->get()
            ->filter(function (User $recipient) use ($event): bool {
                if (filter_var($recipient->email, FILTER_VALIDATE_EMAIL) !== false) {
                    return true;
                }

                Log::warning('Skipping claim-status notification recipient with an invalid email address.', [
                    'user_id' => $recipient->id,
                    'event' => $event,
                ]);

                return false;
            });
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $member = $this->reimbursement->member()->first();
        $claimLabel = $this->reimbursement->or_no ?: 'Claim #'.$this->reimbursement->id;

        return (new MailMessage)
            ->subject('GHP claim update: '.$this->eventLabel())
            ->markdown('emails.claim-status', [
                'recipientName' => $notifiable->name,
                'memberName' => $member?->full_name ?? 'Unknown member',
                'eventLabel' => $this->eventLabel(),
                'claimLabel' => $claimLabel,
                'claimAmount' => number_format((float) $this->reimbursement->or_amount, 2),
                'actorName' => $this->actor?->name ?? 'GHP system',
                'reason' => $this->noteText(),
                'claimUrl' => $member ? route('members.show', $member) : route('dashboard'),
            ]);
    }

    /**
     * The note shown in the email: what was entered for this step. Only a
     * rejection or a void may fall back to the claim's own reason column, and
     * only the one that belongs to that event — never an old value from an
     * earlier step.
     */
    public function noteText(): string
    {
        $note = trim((string) $this->note);

        if ($note === '') {
            $note = trim((string) match ($this->event) {
                Reimbursement::STATUS_REJECTED => $this->reimbursement->reject_reason,
                'voided' => $this->reimbursement->voided_reason,
                default => '',
            });
        }

        return $note !== '' ? $note : 'No additional note was provided.';
    }

    public function eventLabel(): string
    {
        return match ($this->event) {
            Reimbursement::STATUS_DRAFT => 'Draft',
            Reimbursement::STATUS_SUBMITTED => 'Submitted',
            Reimbursement::STATUS_UNDER_REVIEW => 'Under Review',
            Reimbursement::STATUS_APPROVED => 'Approved',
            Reimbursement::STATUS_REJECTED => 'Rejected',
            Reimbursement::STATUS_FOR_PAYMENT => 'Queued for Payment',
            Reimbursement::STATUS_PAID => 'Paid',
            'voided' => 'Voided',
            'unvoided' => 'Un-voided',
            default => ucfirst(str_replace('_', ' ', $this->event)),
        };
    }
}
