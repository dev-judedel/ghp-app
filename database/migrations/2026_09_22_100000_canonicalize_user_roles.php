<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Rollback is intended for reverting this migration as a schema/data
     * deployment step. It cannot distinguish legacy rows from canonical rows
     * created afterward, so those two canonical roles are also mapped back.
     */
    public function up(): void
    {
        DB::table('users')->where('role', 'admin')->update(['role' => 'administrator']);
        DB::table('users')->where('role', 'user')->update(['role' => 'claims_staff']);
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'administrator')->update(['role' => 'admin']);
        DB::table('users')->where('role', 'claims_staff')->update(['role' => 'user']);
    }
};