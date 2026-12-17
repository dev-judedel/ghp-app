<?php

namespace App\Http\Controllers;

use App\Models\BenefitPeriod;
use App\Models\Member;
use App\Models\Reimbursement;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $user = auth()->user();

        // Each block is only computed for the roles that can act on it, so a
        // dashboard never shows (or spends queries on) work a user cannot do.
        $canReviewClaims = $user->canManageClaims();
        $canHandlePayments = $user->canManageFinances();

        $awaitingReview = $canReviewClaims
            ? Reimbursement::notVoided()->whereIn('status', [Reimbursement::STATUS_SUBMITTED, Reimbursement::STATUS_UNDER_REVIEW])->count()
            : 0;
        $draftClaims = $canReviewClaims
            ? Reimbursement::notVoided()->whereIn('status', [Reimbursement::STATUS_DRAFT, Reimbursement::STATUS_REJECTED])->count()
            : 0;
        $awaitingPayment = $canHandlePayments
            ? Reimbursement::notVoided()->whereIn('status', [Reimbursement::STATUS_APPROVED, Reimbursement::STATUS_FOR_PAYMENT])->count()
            : 0;

        // The claims this user can act on next, oldest first.
        $workStatuses = match (true) {
            $canReviewClaims && $canHandlePayments => [Reimbursement::STATUS_SUBMITTED, Reimbursement::STATUS_UNDER_REVIEW, Reimbursement::STATUS_APPROVED, Reimbursement::STATUS_FOR_PAYMENT],
            $canReviewClaims => [Reimbursement::STATUS_SUBMITTED, Reimbursement::STATUS_UNDER_REVIEW],
            $canHandlePayments => [Reimbursement::STATUS_APPROVED, Reimbursement::STATUS_FOR_PAYMENT],
            default => [],
        };

        $attentionClaims = $workStatuses === []
            ? collect()
            : Reimbursement::notVoided()
                ->with('member')
                ->whereIn('status', $workStatuses)
                ->orderBy('updated_at')
                ->limit(8)
                ->get();

        $today = today();

        return view('dashboard', [
            'activeMemberCount' => Member::active()->count(),
            'employeeCount' => Member::active()->employees()->count(),
            'agentCount' => Member::active()->agents()->count(),
            'inactiveMemberCount' => Member::inactive()->count(),
            'reimbursementCount' => Reimbursement::count(),
            'canReviewClaims' => $canReviewClaims,
            'canHandlePayments' => $canHandlePayments,
            'awaitingReview' => $awaitingReview,
            'draftClaims' => $draftClaims,
            'awaitingPayment' => $awaitingPayment,
            'attentionClaims' => $attentionClaims,
            'activeBenefitPeriodCount' => BenefitPeriod::whereDate('from_date', '<=', $today)->whereDate('to_date', '>=', $today)->count(),
            'recentActivity' => $user->isAdmin()
                ? Activity::with('causer')->latest()->limit(5)->get()
                : collect(),
        ]);
    }
}
