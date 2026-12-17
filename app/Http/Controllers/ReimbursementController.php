<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReimbursementRequest;
use App\Http\Requests\VoidReimbursementRequest;
use App\Models\Member;
use App\Models\Reimbursement;
use App\Notifications\ClaimStatusUpdated;
use App\Services\BenefitAccrualService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

class ReimbursementController extends Controller
{
    public function create(Member $member, BenefitAccrualService $accrualService): View
    {
        $member->loadMissing('dependents', 'reimbursements', 'benefitPeriods');

        return view('reimbursements.create', [
            'member' => $member,
            'reimbursement' => null,
            'balance' => $accrualService->calculate($member),
        ]);
    }

    public function edit(Member $member, Reimbursement $reimbursement, BenefitAccrualService $accrualService): View
    {
        abort_unless($reimbursement->member_id === $member->id, 404);
        abort_if($reimbursement->is_voided, 404);

        $member->loadMissing('dependents', 'reimbursements', 'benefitPeriods');

        return view('reimbursements.create', [
            'member' => $member,
            'reimbursement' => $reimbursement,
            'balance' => $accrualService->calculate($member),
        ]);
    }

    public function store(StoreReimbursementRequest $request, Member $member, BenefitAccrualService $accrualService): RedirectResponse
    {
        $member->loadMissing('dependents', 'reimbursements', 'benefitPeriods');
        $balanceBefore = $accrualService->calculate($member);

        // Wrapped so a reimbursement is never left recorded with a
        // not-yet-refreshed (stale) benefit period balance if the refresh
        // step throws — either both succeed or neither is persisted.
        $reimbursement = DB::transaction(function () use ($member, $request, $accrualService) {
            $reimbursement = $member->reimbursements()->create($request->validated());

            $this->refreshCurrentPeriod($member, $accrualService);

            return $reimbursement;
        });

        $message = "Reimbursement of ₱".number_format($reimbursement->or_amount, 2)." recorded for {$member->code}.";

        $message .= ' It is saved as a draft and counts against the GHP fund once it is submitted.';

        if ((float) $reimbursement->or_amount > $balanceBefore['available']) {
            $message .= sprintf(
                ' Note: this exceeds the available balance (₱%s). The full amount is recorded on the receipt, but once the claim is submitted only ₱%s will count against the GHP fund; the remaining ₱%s would not be covered.',
                number_format($balanceBefore['available'], 2),
                number_format($balanceBefore['available'], 2),
                number_format($reimbursement->or_amount - $balanceBefore['available'], 2)
            );
        }

        return redirect()->route('members.show', $member)->with('status', $message);
    }

    public function update(StoreReimbursementRequest $request, Member $member, Reimbursement $reimbursement, BenefitAccrualService $accrualService): RedirectResponse
    {
        abort_unless($reimbursement->member_id === $member->id, 404);

        if ($reimbursement->is_voided) {
            return redirect()->route('members.show', $member)
                ->with('status', 'This reimbursement is voided — unvoid it first before editing.');
        }

        DB::transaction(function () use ($reimbursement, $request, $member, $accrualService) {
            $reimbursement->update($request->validated());

            $this->refreshCurrentPeriod($member, $accrualService);
        });

        return redirect()->route('members.show', $member)
            ->with('status', "Reimbursement updated for {$member->code}.");
    }

    public function void(VoidReimbursementRequest $request, Member $member, Reimbursement $reimbursement, BenefitAccrualService $accrualService): RedirectResponse
    {
        abort_unless($reimbursement->member_id === $member->id, 404);

        if ($reimbursement->is_voided) {
            return redirect()->route('members.show', $member)->with('status', 'That reimbursement is already voided.');
        }

        $actor = $request->user();

        DB::transaction(function () use ($reimbursement, $request, $member, $accrualService, $actor) {
            $reimbursement->void($request->validated('reason'), $actor);

            $this->refreshCurrentPeriod($member, $accrualService);
        });

        $this->notifyClaimStatusChange($reimbursement, 'voided', $actor, $request->validated('reason'));

        return redirect()->route('members.show', $member)
            ->with('status', "Reimbursement of ₱".number_format($reimbursement->or_amount, 2)." voided for {$member->code}. It no longer counts against the GHP fund, but stays on record.");
    }

    public function unvoid(Member $member, Reimbursement $reimbursement, BenefitAccrualService $accrualService): RedirectResponse
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless($reimbursement->member_id === $member->id, 404);

        if (! $reimbursement->is_voided) {
            return redirect()->route('members.show', $member)->with('status', 'That reimbursement was not voided.');
        }

        DB::transaction(function () use ($reimbursement, $member, $accrualService) {
            $reimbursement->unvoid();

            $this->refreshCurrentPeriod($member, $accrualService);
        });

        $this->notifyClaimStatusChange($reimbursement, 'unvoided', auth()->user());

        return redirect()->route('members.show', $member)
            ->with('status', "Reimbursement un-voided for {$member->code} — it now counts against the GHP fund again.");
    }

    public function submit(Member $member, Reimbursement $reimbursement, BenefitAccrualService $accrualService): RedirectResponse
    {
        if ((int) $reimbursement->member_id !== (int) $member->id) {
            return redirect()->route('members.show', $member)->withErrors([
                'status' => 'The selected reimbursement does not belong to this member.',
            ]);
        }

        if (! $reimbursement->canTransitionTo(Reimbursement::STATUS_SUBMITTED)) {
            return redirect()->route('members.show', $member)->withErrors([
                'status' => 'That reimbursement cannot be submitted from its current status: '.$reimbursement->statusLabel().'.',
            ]);
        }

        $this->transition($member, $reimbursement, Reimbursement::STATUS_SUBMITTED, request('remarks'), $accrualService);

        return redirect()->route('members.show', $member)
            ->with('status', 'Reimbursement submitted for review.');
    }

    public function review(Member $member, Reimbursement $reimbursement, BenefitAccrualService $accrualService): RedirectResponse
    {
        if ((int) $reimbursement->member_id !== (int) $member->id) {
            return redirect()->route('members.show', $member)->withErrors([
                'status' => 'The selected reimbursement does not belong to this member.',
            ]);
        }

        if (! $reimbursement->canTransitionTo(Reimbursement::STATUS_UNDER_REVIEW)) {
            return redirect()->route('members.show', $member)->withErrors([
                'status' => 'Only submitted claims can move into review.',
            ]);
        }

        $this->transition($member, $reimbursement, Reimbursement::STATUS_UNDER_REVIEW, request('remarks'), $accrualService);

        return redirect()->route('members.show', $member)
            ->with('status', 'Reimbursement moved to under review.');
    }

    public function approve(Member $member, Reimbursement $reimbursement, BenefitAccrualService $accrualService): RedirectResponse
    {
        if ((int) $reimbursement->member_id !== (int) $member->id) {
            return redirect()->route('members.show', $member)->withErrors([
                'status' => 'The selected reimbursement does not belong to this member.',
            ]);
        }

        if (! $reimbursement->canTransitionTo(Reimbursement::STATUS_APPROVED)) {
            return redirect()->route('members.show', $member)->withErrors([
                'status' => 'Only reimbursements in review can be approved.',
            ]);
        }

        $this->transition($member, $reimbursement, Reimbursement::STATUS_APPROVED, request('remarks'), $accrualService);

        return redirect()->route('members.show', $member)
            ->with('status', 'Reimbursement approved.');
    }

    public function reject(Member $member, Reimbursement $reimbursement, BenefitAccrualService $accrualService): RedirectResponse
    {
        if ((int) $reimbursement->member_id !== (int) $member->id) {
            return redirect()->route('members.show', $member)->withErrors([
                'status' => 'The selected reimbursement does not belong to this member.',
            ]);
        }

        if (! $reimbursement->canTransitionTo(Reimbursement::STATUS_REJECTED)) {
            return redirect()->route('members.show', $member)->withErrors([
                'status' => 'Only reimbursements in review can be rejected.',
            ]);
        }

        $reason = request('reason', request('remarks', 'Rejected by reviewer.'));
        $this->transition($member, $reimbursement, Reimbursement::STATUS_REJECTED, $reason, $accrualService);

        return redirect()->route('members.show', $member)
            ->with('status', 'Reimbursement rejected.');
    }

    public function forPayment(Member $member, Reimbursement $reimbursement, BenefitAccrualService $accrualService): RedirectResponse
    {
        if ((int) $reimbursement->member_id !== (int) $member->id) {
            return redirect()->route('members.show', $member)->withErrors([
                'status' => 'The selected reimbursement does not belong to this member.',
            ]);
        }

        if (! $reimbursement->canTransitionTo(Reimbursement::STATUS_FOR_PAYMENT)) {
            return redirect()->route('members.show', $member)->withErrors([
                'status' => 'Only approved reimbursements can be queued for payment.',
            ]);
        }

        $this->transition($member, $reimbursement, Reimbursement::STATUS_FOR_PAYMENT, request('remarks'), $accrualService);

        return redirect()->route('members.show', $member)
            ->with('status', 'Reimbursement queued for payment.');
    }

    /**
     * Applies a workflow transition and refreshes the current benefit period in
     * the same transaction. A claim's status decides whether it counts against
     * the GHP fund (see Reimbursement::STATUSES_NOT_COUNTED_AGAINST_FUND), so
     * submitting, rejecting and resubmitting must update the stored balance
     * immediately, exactly like filing, editing and voiding already do.
     */
    private function transition(Member $member, Reimbursement $reimbursement, string $status, ?string $remarks, BenefitAccrualService $accrualService): void
    {
        $actor = auth()->user();

        DB::transaction(function () use ($member, $reimbursement, $status, $remarks, $accrualService, $actor) {
            $reimbursement = Reimbursement::query()->whereKey($reimbursement->getKey())->lockForUpdate()->firstOrFail();
            $reimbursement->transitionTo($status, $actor, $remarks);

            $this->refreshCurrentPeriod($member, $accrualService);
        });

        $this->notifyClaimStatusChange($reimbursement, $status, $actor, $remarks);
    }

    private function notifyClaimStatusChange(Reimbursement $reimbursement, string $status, ?\App\Models\User $actor = null, ?string $note = null): void
    {
        // The note is passed explicitly (not read from the claim) because the
        // claim's own remark columns carry old values forward between steps.
        $notification = new ClaimStatusUpdated($reimbursement, $status, $actor, $note);
        $recipients = $notification::recipientsForEvent($status, $actor);

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, $notification);
    }

    /**
     * Refresh the current benefit period so the balance shown on the member
     * page reflects any reimbursement change immediately, same as the
     * "Generate benefit period" action.
     */
    private function refreshCurrentPeriod(Member $member, BenefitAccrualService $accrualService): void
    {
        if ($member->is_active && $member->deduction_start_date !== null) {
            $member->load('dependents', 'reimbursements', 'benefitPeriods');
            $accrualService->accrue($member);
        }
    }
}
