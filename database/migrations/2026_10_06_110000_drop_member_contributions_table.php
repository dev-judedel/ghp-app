<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Removes the manual Contributions Ledger.
 *
 * Employee GHP contributions are deducted through payroll, so the application
 * no longer records them. The original create migration
 * (2026_09_29_100002_create_member_contributions_table) is kept untouched so
 * migration history stays intact for databases that already ran it.
 *
 * Audit-log rows written by the old ledger are KEPT (who recorded what, and
 * when, is still readable in the Activity Log). Only their pointer to the
 * deleted App\Models\MemberContribution class is cleared, because Laravel
 * cannot load a subject whose model class no longer exists.
 *
 * WARNING: dropping the table permanently deletes any contribution rows that
 * were recorded. Back up (or export) member_contributions first if those
 * records matter. down() restores the empty table structure only.
 */
return new class extends Migration
{
    private const REMOVED_MODEL = 'App\\Models\\MemberContribution';

    public function up(): void
    {
        if (Schema::hasTable('activity_log')) {
            DB::table('activity_log')
                ->where('subject_type', self::REMOVED_MODEL)
                ->update(['subject_type' => null, 'subject_id' => null]);
        }

        Schema::dropIfExists('member_contributions');
    }

    public function down(): void
    {
        if (Schema::hasTable('member_contributions')) {
            return;
        }

        // Same structure as 2026_09_29_100002_create_member_contributions_table.
        Schema::create('member_contributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->foreignId('benefit_period_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->unsignedTinyInteger('contribution_tier')->default(75);
            $table->date('contribution_date');
            $table->string('reference_no')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['member_id', 'contribution_date']);
            $table->unique(['member_id', 'reference_no']);
        });
    }
};
