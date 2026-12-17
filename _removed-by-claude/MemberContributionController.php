<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMemberContributionRequest;
use App\Models\Member;
use App\Services\BenefitAccrualService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class MemberContributionController extends Controller
{
    public function create(Member $member, BenefitAccrualService $accrualService): View
    {
        $member->loadMissing('dependents');

        return view('contributions.create', [
            'member' => $member,
            'suggestedTier' => $accrualService->contributionTier($member),
        ]);
    }

    public function store(StoreMemberContributionRequest $request, Member $member, BenefitAccrualService $accrualService): RedirectResponse
    {
        $validated = $request->validated();
        $date = Carbon::parse($validated['contribution_date'])->toDateString();

        // Existing rule (unchanged): 75 with no dependents, 100 with any.
        // Only used when the user leaves the tier on "automatic".
        $member->loadMissing('dependents');
        $tier = $validated['contribution_tier'] ?? $accrualService->contributionTier($member);

        // Link the entry to the benefit period covering the contribution date
        // (null when the member has no period for that date). This is what
        // makes the entry appear on that period's receipt.
        $period = $member->benefitPeriods()
            ->whereDate('from_date', '<=', $date)
            ->whereDate('to_date', '>=', $date)
            ->first();

        $member->contributions()->create([
            'benefit_period_id' => $period?->id,
            'amount' => $validated['amount'],
            'contribution_tier' => $tier,
            'contribution_date' => $date,
            'reference_no' => $validated['reference_no'] ?? null,
            'recorded_by' => $request->user()->id,
            'remarks' => $validated['remarks'] ?? null,
        ]);

        return redirect()->route('members.show', $member)
            ->with('status', 'Contribution recorded for '.$member->code.'.');
    }
}
