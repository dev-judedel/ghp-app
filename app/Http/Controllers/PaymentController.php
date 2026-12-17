<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentRequest;
use App\Models\Member;
use App\Models\Reimbursement;
use App\Notifications\ClaimStatusUpdated;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function create(Member $member, Reimbursement $reimbursement): View|RedirectResponse
    {
        if ((int) $reimbursement->member_id !== (int) $member->id) {
            abort(404);
        }

        if ($reimbursement->is_voided || $reimbursement->status === Reimbursement::STATUS_PAID || $reimbursement->payment()->exists()) {
            return redirect()->route('members.show', $member)
                ->with('error', 'This reimbursement cannot accept another payment.');
        }

        if (! in_array($reimbursement->status, [Reimbursement::STATUS_APPROVED, Reimbursement::STATUS_FOR_PAYMENT], true)) {
            return redirect()->route('members.show', $member)
                ->with('error', 'Only approved or queued reimbursements can be paid.');
        }

        return view('payments.create', compact('member', 'reimbursement'));
    }

    private function notifyPaymentStatusChange(Reimbursement $reimbursement, $actor, ?string $note = null): void
    {
        $notification = new ClaimStatusUpdated($reimbursement, Reimbursement::STATUS_PAID, $actor, $note);
        $recipients = ClaimStatusUpdated::recipientsForEvent(Reimbursement::STATUS_PAID, $actor);

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, $notification);
    }

    public function store(StorePaymentRequest $request, Member $member, Reimbursement $reimbursement): RedirectResponse
    {
        if ((int) $reimbursement->member_id !== (int) $member->id) {
            return redirect()->route('members.show', $member)->withErrors([
                'status' => 'The selected reimbursement does not belong to this member.',
            ]);
        }

        if ($reimbursement->is_voided) {
            return redirect()->route('members.show', $member)->with('status', 'This reimbursement is voided and cannot be paid.');
        }

        if ($reimbursement->status === Reimbursement::STATUS_PAID) {
            return redirect()->route('members.show', $member)->with('status', 'This reimbursement has already been paid.');
        }

        if (! in_array($reimbursement->status, [Reimbursement::STATUS_APPROVED, Reimbursement::STATUS_FOR_PAYMENT], true)) {
            return redirect()->route('members.show', $member)->withErrors([
                'status' => 'Only approved or queued reimbursements can be paid.',
            ]);
        }

        if ($reimbursement->payment()->exists()) {
            return redirect()->route('members.show', $member)->withErrors([
                'amount' => 'A payment already exists for this reimbursement.',
            ]);
        }

        $validated = $request->validated();
        $amount = (float) $validated['amount'];

        $actor = $request->user();

        DB::transaction(function () use ($reimbursement, $validated, $actor, $amount) {
            $reimbursement = Reimbursement::query()->whereKey($reimbursement->getKey())->lockForUpdate()->firstOrFail();

            // An approved claim is allowed to be paid directly, but the
            // workflow only permits approved -> for_payment -> paid. Queue it
            // first, otherwise transitionTo(PAID) throws and the request 500s.
            if ($reimbursement->status === Reimbursement::STATUS_APPROVED) {
                $reimbursement->transitionTo(Reimbursement::STATUS_FOR_PAYMENT, $actor, 'Queued for payment.');
            }

            $reimbursement->payment()->create([
                'amount' => $amount,
                'payment_date' => $validated['payment_date'],
                'payment_method' => $validated['payment_method'],
                'payment_reference' => $validated['payment_reference'] ?? null,
                'check_number' => $validated['check_number'] ?? null,
                'remarks' => $validated['remarks'] ?? null,
                'processed_by' => $actor->id,
            ]);

            $reimbursement->transitionTo(Reimbursement::STATUS_PAID, $actor, $validated['remarks'] ?? 'Payment processed.');
        });

        // Only a remark the user actually typed goes in the email, not the
        // 'Payment processed.' fallback used for the claim's own history.
        $this->notifyPaymentStatusChange($reimbursement, $actor, $validated['remarks'] ?? null);

        return redirect()->route('members.show', $member)
            ->with('status', 'Payment of ₱'.number_format($amount, 2).' recorded for '.$member->code.'.');
    }
}
