<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SESSION_DRIVER=database requires this table, but no migration for it
     * ever existed in this project — the table was created directly in
     * jim_ghp at some point outside of Laravel's migration system (see
     * task.md § audit pass (2026-09-22)). Guarded with hasTable() so this
     * is a safe no-op here (marks the migration as run without touching
     * real session data) while still working correctly on a fresh install
     * that doesn't have the table yet.
     */
    public function up(): void
    {
        if (Schema::hasTable('sessions')) {
            return;
        }

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Deliberately does NOT drop the table on rollback — since this
     * migration didn't create it in most environments (jim_ghp already had
     * it), dropping it here could destroy real, active session data on a
     * `migrate:rollback`. Drop it by hand if you specifically need to.
     */
    public function down(): void
    {
        //
    }
};
