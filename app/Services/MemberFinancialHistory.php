<?php

namespace App\Services;

use App\Models\BenefitAmountAdjustment;
use App\Models\BenefitPeriod;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Reimbursement;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Read-only view model for the "Financial history" section of the Member
 * Profile. It WRITES NOTHING and stores nothing: every line is derived from
 * records that already exist (benefit_periods, reimbursements, payments,
 * benefit_amount_adjustments) using the existing rules.
 *
 * How each record affects the member's money (all rules already existed):
 *
 *  - Accrual / carry-forward  -> INCREASE the benefit balance. They are not
 *    stored per month, so they are re-derived with BenefitAccrualService
 *    (countAccruedMonths / carryForward), the same code that produces
 *    benefit_periods.ghp_used / ghp_available.
 *  - Claims -> DECREASE the benefit balance only when they count against the
 *    fund: not voided and not Draft/Rejected
 *    (Reimbursement::STATUSES_NOT_COUNTED_AGAINST_FUND).
 *  - Payments -> cash paid out. They never change the balance: the claim
 *    already counted when it was submitted.
 *  - Amount adjustments -> change the annual allowance. accrue() re-derives
 *    accruals from the current allowance, so an adjustment is shown as an
 *    informational line, not as a separate balance movement.
 *
 * The running balance is the same arithmetic as BenefitAccrualService::
 * calculate(): (carry-forward + accrued) - counted claims, never displayed
 * below zero. The itemised total is compared with the STORED period balance;
 * a mismatch is surfaced to the user, never hidden.
 */
class MemberFinancialHistory
{
    private const TOLERANCE = 0.01;

    public function __construct(private BenefitAccrualService $accrual)
    {
    }

    /**
     * @return array{has_history: bool, summary: array<string, mixed>, groups: array<int, array<string, mixed>>}
     */
    public function build(Member $member, ?CarbonInterface $asOf = null): array
    {
        $asOf = ($asOf ?? Carbon::now())->copy();

        // A fixed number of queries, however many records the member has.
        // (Reimbursements are queried separately: the profile page eager-loads
        // only the latest 20 on $member->reimbursements, and history needs all.)
        $member->loadMissing(['benefitPeriods', 'amountAdjustments']);

        $claims = Reimbursement::query()
            ->where('member_id', $member->id)
            ->with('payment.processedBy')
            ->orderBy('or_date')
            ->orderBy('id')
            ->get();

        $periods = $member->benefitPeriods
            ->sortByDesc(fn (BenefitPeriod $period) => $period->from_date->timestamp)
            ->values();

        $events = [];

        foreach ($claims as $claim) {
            $events[] = $this->claimEvent($claim);

            if ($claim->payment !== null) {
                $events[] = $this->paymentEvent($claim, $claim->payment);
            }
        }

        foreach ($member->amountAdjustments as $adjustment) {
            $events[] = $this->adjustmentEvent($adjustment);
        }

        $perPeriod = [];
        $outside = [];

        foreach ($events as $event) {
            $period = $this->periodFor($event, $periods);

            if ($period !== null) {
                $perPeriod[$period->id][] = $event;
            } else {
                $outside[] = $event;
            }
        }

        $groups = [];

        foreach ($periods as $period) {
            $groups[] = $this->periodGroup($member, $period, $periods, $perPeriod[$period->id] ?? [], $asOf);
        }

        if ($outside !== []) {
            $groups[] = $this->outsideGroup($outside);
        }

        $summary = $this->summary($claims, $periods, $member);

        // Display-only total: the monthly accrual + carry-forward lines already
        // derived for each coverage year, added together. Nothing new is calculated.
        $summary['credited'] = [
            'total' => round((float) array_sum(array_column($groups, 'credited')), 2),
        ];

        return [
            'has_history' => $groups !== [],
            'summary' => $summary,
            'groups' => $groups,
        ];
    }

    // ------------------------------------------------------------------
    // Summary cards
    // ------------------------------------------------------------------

    private function summary(Collection $claims, Collection $periods, Member $member): array
    {
        $notCounted = Reimbursement::STATUSES_NOT_COUNTED_AGAINST_FUND;

        $counted = $claims->filter(
            fn (Reimbursement $claim) => ! $claim->is_voided && ! in_array($claim->status, $notCounted, true)
        );

        $pending = $counted->filter(fn (Reimbursement $claim) => in_array($claim->status, [
            Reimbursement::STATUS_SUBMITTED,
            Reimbursement::STATUS_UNDER_REVIEW,
            Reimbursement::STATUS_APPROVED,
            Reimbursement::STATUS_FOR_PAYMENT,
        ], true));

        $paidOut = $claims
            ->filter(fn (Reimbursement $claim) => ! $claim->is_voided && $claim->payment !== null)
            ->sum(fn (Reimbursement $claim) => (float) $claim->payment->amount);

        $latest = $periods->first();
        $today = Carbon::today()->toDateString();

        return [
            'used' => [
                // What the system treats as used (capped at the fund), summed over all periods.
                'total' => round((float) $periods->sum(fn (BenefitPeriod $period) => (float) $period->ghp_used), 2),
                'counted_claims' => round((float) $counted->sum(fn (Reimbursement $claim) => (float) $claim->or_amount), 2),
                'pending' => round((float) $pending->sum(fn (Reimbursement $claim) => (float) $claim->or_amount), 2),
                'paid_out' => round((float) $paidOut, 2),
            ],
            'adjustments' => [
                'net' => round((float) $member->amountAdjustments->sum(
                    fn (BenefitAmountAdjustment $a) => (float) $a->new_amount - (float) $a->old_amount
                ), 2),
                'count' => $member->amountAdjustments->count(),
                'manual' => (bool) $member->ghp_amount_is_manual,
            ],
            'balance' => [
                'available' => $latest ? (float) $latest->ghp_available : null,
                'allowance' => $latest ? (float) $latest->ghp_amount : null,
                'period_label' => $latest
                    ? $latest->from_date->format('M d, Y').' – '.$latest->to_date->format('M d, Y')
                    : null,
                'is_current' => $latest
                    && $today >= $latest->from_date->toDateString()
                    && $today <= $latest->to_date->toDateString(),
            ],
            'excluded' => [
                'voided' => $claims->where('is_voided', true)->count(),
                'rejected' => $claims->where('is_voided', false)->where('status', Reimbursement::STATUS_REJECTED)->count(),
                'draft' => $claims->where('is_voided', false)->where('status', Reimbursement::STATUS_DRAFT)->count(),
            ],
        ];
    }

    // ------------------------------------------------------------------
    // Groups
    // ------------------------------------------------------------------

    /**
     * One coverage period: its carry-forward and monthly accruals (derived)
     * plus every claim/payment/adjustment dated inside it, with
     * a running benefit balance.
     *
     * @param  array<int, array<string, mixed>>  $events
     */
    private function periodGroup(Member $member, BenefitPeriod $period, Collection $periods, array $events, CarbonInterface $asOf): array
    {
        $from = $period->from_date->copy()->startOfDay();
        $to = $period->to_date->copy()->endOfDay();

        $ledger = [];

        // Carry-forward: the same lookup BenefitAccrualService::calculate() uses
        // (the period that ended the day before this one started).
        $prior = $periods->first(
            fn (BenefitPeriod $p) => $p->to_date->toDateString() === $from->copy()->subDay()->toDateString()
        );
        $carry = $this->accrual->carryForward($prior);

        if ($carry > 0) {
            $ledger[] = $this->carryEvent($from, $carry, $prior);
        }

        // Monthly accrual. The service only returns a COUNT of accrued months,
        // so ask it month by month and treat each increase as one accrual line.
        $dedStart = $member->deduction_start_date ?? $from;
        $accrualStart = $dedStart->greaterThan($from) ? $dedStart->copy() : $from->copy();
        $allowance = (float) $period->ghp_amount;
        $rate = $allowance / 12;
        $limit = $asOf->lessThan($to) ? $asOf->copy() : $to->copy();

        $previousCount = 0;
        $previousTotal = 0.0;
        $cursor = $from->copy()->startOfMonth();

        while ($cursor->lte($limit)) {
            $count = $this->accrual->countAccruedMonths($accrualStart->copy(), $to->copy(), $cursor->copy()->endOfMonth());

            if ($count > $previousCount) {
                $total = round($rate * $count, 2);
                $amount = round($total - $previousTotal, 2);

                if ($amount > 0) {
                    $ledger[] = $this->accrualEvent($cursor->copy(), $amount, $allowance);
                }

                $previousCount = $count;
                $previousTotal = $total;
            }

            $cursor = $cursor->copy()->addMonthNoOverflow();
        }

        $all = $this->sortEvents(array_merge($ledger, $events));

        $raw = 0.0;
        $claimed = 0.0;
        $credited = 0.0;

        foreach ($all as &$entry) {
            if ($entry['affects_balance']) {
                $raw = round($raw + $entry['balance_delta'], 2);
                $entry['balance'] = max($raw, 0.0);
            }

            if ($entry['kind'] === 'claim' && $entry['counted']) {
                $claimed += $entry['amount'];
            }

            if (in_array($entry['kind'], ['carry', 'accrual'], true)) {
                $credited += $entry['amount'];
            }
        }
        unset($entry);

        $recomputed = max(round($raw, 2), 0.0);
        $stored = (float) $period->ghp_available;
        $balanced = abs($recomputed - $stored) <= self::TOLERANCE;
        $used = (float) $period->ghp_used;
        $today = Carbon::today()->toDateString();

        $status = $today < $from->toDateString()
            ? ['Upcoming', 'badge-info']
            : ($today > $to->toDateString() ? ['Completed/Expired', 'badge-warn'] : ['Active', 'badge-ok']);

        return [
            'key' => 'period-'.$period->id,
            'is_period' => true,
            'label' => $period->from_date->format('M d, Y').' – '.$period->to_date->format('M d, Y'),
            'status' => $status[0],
            'status_class' => $status[1],
            'allowance' => $allowance,
            'used' => $used,
            'available' => $stored,
            'claimed' => round($claimed, 2),
            'credited' => round($credited, 2),
            // Counted claims beyond the fund are recorded in full but only the
            // available part counts as used (existing capping rule).
            'uncovered' => $balanced ? max(round($claimed - $used, 2), 0.0) : 0.0,
            'balanced' => $balanced,
            'recomputed' => $recomputed,
            'entries' => array_reverse($all),
        ];
    }

    /**
     * Records that fall outside every recorded coverage period (for example a
     * payment dated before the first period). Listed for completeness; there is
     * no balance to run, so no running balance is shown.
     *
     * @param  array<int, array<string, mixed>>  $events
     */
    private function outsideGroup(array $events): array
    {
        return [
            'key' => 'outside-periods',
            'is_period' => false,
            'label' => 'Outside any recorded coverage period',
            'status' => null,
            'status_class' => null,
            'allowance' => null,
            'used' => null,
            'available' => null,
            'claimed' => 0.0,
            'credited' => 0.0,
            'uncovered' => 0.0,
            'balanced' => true,
            'recomputed' => null,
            'entries' => array_reverse($this->sortEvents($events)),
        ];
    }

    private function periodFor(array $event, Collection $periods): ?BenefitPeriod
    {
        $day = $event['date']->toDateString();

        return $periods->first(
            fn (BenefitPeriod $period) => $day >= $period->from_date->toDateString()
                && $day <= $period->to_date->toDateString()
        );
    }

    /** Oldest first; on the same day: carry-forward, accrual, adjustment, claim, payment. */
    private function sortEvents(array $events): array
    {
        usort($events, fn (array $a, array $b) => [$a['date']->toDateString(), $a['order'], $a['sort']]
            <=> [$b['date']->toDateString(), $b['order'], $b['sort']]);

        return $events;
    }

    // ------------------------------------------------------------------
    // Event builders
    // ------------------------------------------------------------------

    private function carryEvent(CarbonInterface $from, float $amount, ?BenefitPeriod $prior): array
    {
        return $this->event([
            'kind' => 'carry',
            'order' => 0,
            'date' => $from->copy(),
            'title' => 'Carry-forward',
            'type_label' => 'Carry-forward',
            'summary' => 'Carried over from the previous coverage year',
            'description' => '10% of last year\'s allowance ('.self::peso((float) $prior->ghp_amount).'), added because none of last year\'s benefit was used.',
            'status_label' => 'Applied',
            'status_class' => 'badge-info',
            'amount' => $amount,
            'sign' => '+',
            'tone' => 'in',
            'effect' => 'Increases benefit balance',
            'affects_balance' => true,
            'balance_delta' => $amount,
        ]);
    }

    private function accrualEvent(CarbonInterface $month, float $amount, float $allowance): array
    {
        return $this->event([
            'kind' => 'accrual',
            'order' => 1,
            'date' => $month->copy(),
            'title' => 'Monthly accrual',
            'type_label' => 'Accrual',
            'summary' => 'Benefit credited for '.$month->format('F Y'),
            'description' => 'Benefit accrued for '.$month->format('F Y').' ('.self::peso($allowance).' yearly allowance ÷ 12).',
            'status_label' => 'Accrued',
            'status_class' => 'badge-info',
            'amount' => $amount,
            'sign' => '+',
            'tone' => 'in',
            'effect' => 'Increases benefit balance',
            'affects_balance' => true,
            'balance_delta' => $amount,
        ]);
    }

    private function claimEvent(Reimbursement $claim): array
    {
        $voided = (bool) $claim->is_voided;
        $status = (string) $claim->status;
        $counted = ! $voided && ! in_array($status, Reimbursement::STATUSES_NOT_COUNTED_AGAINST_FUND, true);
        $amount = (float) $claim->or_amount;

        $reference = $claim->or_no ? 'OR '.$claim->or_no : 'Claim #'.$claim->id;
        $subject = $claim->hospital_name ? $reference.' · '.$claim->hospital_name : $reference;

        $explanation = match (true) {
            $voided => 'Voided'.($claim->voided_reason ? ' — '.$claim->voided_reason : '').' (it was '.$claim->statusLabel().'). It does not count against the fund.',
            $status === Reimbursement::STATUS_DRAFT => 'Draft — not submitted yet, so it does not reduce the fund.',
            $status === Reimbursement::STATUS_SUBMITTED => 'Submitted and waiting for review. Counts against the fund while pending.',
            $status === Reimbursement::STATUS_UNDER_REVIEW => 'Under review. Counts against the fund while pending.',
            $status === Reimbursement::STATUS_APPROVED => 'Approved, waiting for Finance to pay it. Counts against the fund.',
            $status === Reimbursement::STATUS_FOR_PAYMENT => 'Queued for payment. Counts against the fund.',
            $status === Reimbursement::STATUS_PAID => 'Paid. Counts against the fund.',
            $status === Reimbursement::STATUS_REJECTED => 'Rejected'.($claim->reject_reason ? ' — '.$claim->reject_reason : '').'. The amount is released back to the fund.',
            $status === Reimbursement::STATUS_LEGACY => 'Imported from the legacy system. Counts against the fund.',
            default => '',
        };

        return $this->event([
            'kind' => 'claim',
            'order' => 3,
            'sort' => (int) $claim->id,
            'date' => $claim->or_date->copy(),
            'title' => 'Reimbursement claim',
            'type_label' => 'Claim',
            'summary' => 'Hospitalization claim — '.($voided ? 'Voided' : $claim->statusLabel()).($claim->or_no ? ' · OR '.$claim->or_no : ''),
            'description' => trim($subject.'. '.$explanation),
            'claim_status' => $voided ? 'voided' : $status,
            'amount' => $amount,
            'sign' => $counted ? '−' : '',
            'tone' => $counted ? 'out' : 'muted',
            'effect' => $counted ? 'Decreases benefit balance' : ($voided ? 'Voided — not counted' : 'Not counted'),
            'struck' => $voided,
            'muted_row' => ! $counted,
            'counted' => $counted,
            'affects_balance' => $counted,
            'balance_delta' => $counted ? -$amount : 0.0,
        ]);
    }

    private function paymentEvent(Reimbursement $claim, Payment $payment): array
    {
        $reference = $claim->or_no ? 'OR '.$claim->or_no : 'claim #'.$claim->id;
        $method = ucwords(str_replace(['_', '-'], ' ', (string) $payment->payment_method));
        $detail = $payment->check_number ?: $payment->payment_reference;
        $paid = (float) $payment->amount;
        $claimAmount = (float) $claim->or_amount;

        $text = "Payment for {$reference} by {$method}".($detail ? " ({$detail})" : '');
        $text .= $payment->processedBy ? ', processed by '.$payment->processedBy->name.'.' : '.';

        if ($paid + 0.005 < $claimAmount) {
            $text .= ' Partial payment — '.self::peso($claimAmount - $paid).' less than the claim amount.';
        }

        if ($claim->is_voided) {
            $text .= ' The claim was later voided.';
        }

        $text .= ' The claim already counted against the fund when it was submitted.';

        return $this->event([
            'kind' => 'payment',
            'order' => 5,
            'sort' => (int) $payment->id,
            'date' => $payment->payment_date->copy(),
            'title' => 'Payment to member',
            'type_label' => 'Payment',
            'summary' => ($paid + 0.005 < $claimAmount ? 'Partial claim payment released' : 'Claim payment released').($claim->or_no ? ' · OR '.$claim->or_no : ''),
            'description' => $text,
            'status_label' => $claim->is_voided ? 'Claim voided' : 'Paid',
            'status_class' => $claim->is_voided ? 'badge-warn' : 'badge-ok',
            'amount' => $paid,
            'sign' => '−',
            'tone' => 'neutral',
            'effect' => 'Cash paid out — no further change to the benefit balance',
        ]);
    }

    private function adjustmentEvent(BenefitAmountAdjustment $adjustment): array
    {
        $old = (float) $adjustment->old_amount;
        $new = (float) $adjustment->new_amount;
        $delta = $new - $old;

        $text = 'Yearly allowance changed from '.self::peso($old).' to '.self::peso($new).'.';
        $text .= $adjustment->reason ? ' Reason: '.$adjustment->reason.'.' : '';
        $text .= $adjustment->request_reference ? ' Ref: '.$adjustment->request_reference.'.' : '';
        $text .= $adjustment->recorded_by ? ' Recorded by '.$adjustment->recorded_by.'.' : '';

        return $this->event([
            'kind' => 'adjustment',
            'order' => 2,
            'sort' => (int) $adjustment->id,
            'date' => ($adjustment->requested_at ?? $adjustment->created_at)->copy(),
            'title' => 'GHP amount adjustment',
            'type_label' => 'Adjustment',
            'summary' => 'Yearly allowance changed: '.self::peso($old).' → '.self::peso($new),
            'description' => $text,
            'status_label' => 'Applied',
            'status_class' => 'badge-info',
            'amount' => abs($delta),
            'sign' => $delta > 0 ? '+' : ($delta < 0 ? '−' : ''),
            'tone' => $delta > 0 ? 'in' : ($delta < 0 ? 'out' : 'neutral'),
            'effect' => 'Changes the yearly allowance (accruals are recalculated from it)',
        ]);
    }

    /** Fills in the defaults so every entry has the same shape. */
    private function event(array $event): array
    {
        return $event + [
            'sort' => 0,
            'type_label' => null,
            'summary' => null,
            'period_id' => null,
            'claim_status' => null,
            'status_label' => null,
            'status_class' => null,
            'struck' => false,
            'muted_row' => false,
            'counted' => false,
            'affects_balance' => false,
            'balance_delta' => 0.0,
            'balance' => null,
        ];
    }

    private static function peso(float $value): string
    {
        return '₱'.number_format($value, 2);
    }
}
