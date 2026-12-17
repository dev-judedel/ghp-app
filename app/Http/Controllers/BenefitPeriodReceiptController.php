<?php

namespace App\Http\Controllers;

use App\Models\BenefitPeriod;
use App\Models\Member;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Read-only receipts for an existing Benefit Period: a print-friendly page and
 * a PDF download. Nothing here writes to benefit_periods or any related table —
 * every figure shown is the value already stored for the period (no
 * recalculation, no BenefitAccrualService). The only write is an activity-log
 * entry recording who opened/downloaded the document.
 *
 * Access follows members.show (the page that shows Benefit Periods): see the
 * role middleware on these routes in routes/web.php. The routes are also
 * scope-bound, so a period that doesn't belong to the {member} in the URL is a
 * 404 rather than a way to read someone else's period.
 */
class BenefitPeriodReceiptController extends Controller
{
    public function show(Request $request, Member $member, BenefitPeriod $benefitPeriod): View
    {
        $data = $this->receiptData($request, $member, $benefitPeriod);

        // The browser's print dialog can't be observed, so this records that
        // the print view was opened — not that paper actually came out.
        $this->logAccess($request, $benefitPeriod, $data['reference'], $member, 'receipt_viewed',
            "Opened Benefit Period receipt {$data['reference']} for printing (member {$member->code})");

        return view('benefit-periods.receipt', $data + [
            'autoPrint' => $request->boolean('print'),
        ]);
    }

    public function download(Request $request, Member $member, BenefitPeriod $benefitPeriod): Response
    {
        $data = $this->receiptData($request, $member, $benefitPeriod);

        $pdf = Pdf::loadView('benefit-periods.receipt-pdf', $data)->setPaper('a4', 'portrait');

        $this->logAccess($request, $benefitPeriod, $data['reference'], $member, 'receipt_downloaded',
            "Downloaded Benefit Period receipt {$data['reference']} as PDF (member {$member->code})");

        return $pdf->download("benefit-period-{$data['reference']}.pdf");
    }

    /**
     * Shared by the print page and the PDF so the two always show the same
     * thing. Everything is read straight from stored columns.
     *
     * @return array<string, mixed>
     */
    private function receiptData(Request $request, Member $member, BenefitPeriod $benefitPeriod): array
    {
        $member->loadMissing(['division', 'department']);
        $benefitPeriod->loadMissing(['division', 'department']);

        return [
            'member' => $member,
            'period' => $benefitPeriod,
            // benefit_periods has no reference/code column, so the row id is
            // the identifier: stable, unique, and needs no schema change.
            'reference' => sprintf('BP-%06d', $benefitPeriod->id),
            // Same rule the member page uses for its status badge.
            'status' => today()->lt($benefitPeriod->from_date)
                ? 'Upcoming'
                : (today()->gt($benefitPeriod->to_date) ? 'Completed/Expired' : 'Active'),
            'division' => $benefitPeriod->division ?? $member->division,
            'department' => $benefitPeriod->department ?? $member->department,
            'generatedBy' => $request->user(),
            'generatedAt' => now(),
        ];
    }

    private function logAccess(Request $request, BenefitPeriod $benefitPeriod, string $reference, Member $member, string $event, string $description): void
    {
        activity('benefit_period')
            ->causedBy($request->user())
            ->performedOn($benefitPeriod)
            ->event($event)
            ->withProperties(['reference' => $reference, 'member_code' => $member->code])
            ->log($description);
    }
}
