<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Reimbursements recorded before the claim workflow existed have no real
     * workflow history. The workflow migration (2026_09_29_100000) gave every
     * existing row the column default 'draft', which made historical claims
     * look unsubmitted and eligible for Submit/Review/Payment.
     *
     * A row is treated as legacy only when ALL of these hold, so a claim that
     * someone genuinely started in the workflow is never touched:
     *   - status is still 'draft' and no workflow timestamp/actor is set
     *   - it has no payment
     *   - it was created before the workflow migration was authored
     *     (the status column did not exist before then, so no real workflow
     *     draft can be older than this) — or has no created_at at all.
     *
     * This uses the query builder on purpose: it is a one-off data correction
     * for thousands of rows and must not write thousands of activity-log
     * entries or touch updated_at.
     *
     * NOTE: if the database was re-imported with `ghp:import-legacy --fresh`
     * after 2026-09-29, those rows are newer than the cutoff — but the
     * importer now sets the 'legacy' status itself, so they are already fine.
     */
    private const WORKFLOW_CUTOFF = '2026-09-29 00:00:00';

    private const REMARK = 'Imported from the legacy system before the claim workflow existed.';

    public function up(): void
    {
        DB::table('reimbursements')
            ->where('status', 'draft')
            ->whereNull('submitted_at')
            ->whereNull('reviewed_at')
            ->whereNull('approved_at')
            ->whereNull('rejected_at')
            ->whereNull('paid_at')
            ->whereNull('reviewer_id')
            ->whereNull('approver_id')
            ->whereNotIn('id', DB::table('payments')->select('reimbursement_id'))
            ->where(function ($query) {
                $query->whereNull('created_at')
                    ->orWhere('created_at', '<', self::WORKFLOW_CUTOFF);
            })
            ->update([
                'status' => 'legacy',
                'status_remarks' => self::REMARK,
            ]);
    }

    public function down(): void
    {
        DB::table('reimbursements')
            ->where('status', 'legacy')
            ->where('status_remarks', self::REMARK)
            ->update([
                'status' => 'draft',
                'status_remarks' => null,
            ]);
    }
};
