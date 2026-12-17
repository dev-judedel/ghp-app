<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAmountAdjustmentRequest;
use App\Models\Member;
use App\Services\BenefitAccrualService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AmountAdjustmentController extends Controller
{
    public function create(Member $member): View
    {
        return view('amount-adjustments.create', compact('member'));
    }

    public function store(StoreAmountAdjustmentRequest $request, Member $member, BenefitAccrualService $accrualService): RedirectResponse
    {
        $validated = $request->validated();

        $member = DB::transaction(function () use ($member, $validated, $request, $accrualService) {
            $lockedMember = Member::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
            $oldAmount = (float) $lockedMember->ghp_amount;
            $newAmount = (float) $validated['new_amount'];

            $lockedMember->amountAdjustments()->create([
                'old_amount' => $oldAmount,
                'new_amount' => $newAmount,
                'reason' => $validated['reason'],
                'request_reference' => $validated['request_reference'] ?? null,
                'requested_at' => $validated['requested_at'] ?? now()->toDateString(),
                'recorded_by' => $request->user()->name,
            ]);

            // This is what makes the override stick — see BenefitAccrualService::
            // resolveGhpAmount(). Without ghp_amount_is_manual, the next
            // dependent change or "Generate benefit period" click would
            // silently recalculate this back to 3600/4200.
            $lockedMember->update([
                'ghp_amount' => $newAmount,
                'ghp_amount_is_manual' => true,
            ]);

            $this->refreshCurrentPeriod($lockedMember, $accrualService);

            return $lockedMember;
        });

        return redirect()->route('members.show', $member)
            ->with('status', "GHP amount for {$member->code} changed from ₱".number_format((float) $member->ghp_amount, 2)." to ₱".number_format((float) $request->validated('new_amount'), 2).'. This override will stick until reverted to automatic.');
    }

    public function revertToAutomatic(Member $member, BenefitAccrualService $accrualService): RedirectResponse
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        if (! $member->ghp_amount_is_manual) {
            return redirect()->route('members.show', $member)->with('status', 'This member is already on the automatic GHP amount.');
        }

        $member = DB::transaction(function () use ($member, $accrualService) {
            $lockedMember = Member::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
            $oldAmount = (float) $lockedMember->ghp_amount;

            $lockedMember->update(['ghp_amount_is_manual' => false]);
            $lockedMember->loadMissing('dependents');
            $newAmount = $accrualService->resolveGhpAmount($lockedMember);
            $lockedMember->update(['ghp_amount' => $newAmount]);

            $lockedMember->amountAdjustments()->create([
                'old_amount' => $oldAmount,
                'new_amount' => $newAmount,
                'reason' => 'Reverted to automatic (based on current dependents)',
                'request_reference' => null,
                'requested_at' => now()->toDateString(),
                'recorded_by' => auth()->user()->name,
            ]);

            $this->refreshCurrentPeriod($lockedMember, $accrualService);

            return $lockedMember;
        });

        return redirect()->route('members.show', $member)
            ->with('status', "GHP amount for {$member->code} reverted to automatic (₱".number_format((float) $member->ghp_amount, 2).' based on current dependents).');
    }

    private function refreshCurrentPeriod(Member $member, BenefitAccrualService $accrualService): void
    {
        if ($member->is_active && $member->deduction_start_date !== null) {
            $member->load('dependents', 'reimbursements', 'benefitPeriods');
            $accrualService->accrue($member);
        }
    }
}
