<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The 'viewer' role was renamed to 'member_records_staff' to match the
     * original spec (Administrator / Claims Staff / Member-Records Staff /
     * Finance Staff) — see task.md § audit pass (2026-09-22). This just
     * updates existing rows; App\Models\User::ROLE_MEMBER_RECORDS_STAFF is
     * the new canonical value going forward.
     */
    public function up(): void
    {
        DB::table('users')->where('role', 'viewer')->update(['role' => 'member_records_staff']);
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'member_records_staff')->update(['role' => 'viewer']);
    }
};
