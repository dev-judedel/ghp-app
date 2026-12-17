<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereIn('role', ['member_records_staff', 'member_records', 'member/records_staff', 'records'])
            ->update(['role' => 'records_staff']);
    }

    public function down(): void
    {
        DB::table('users')
            ->where('role', 'records_staff')
            ->update(['role' => 'member_records_staff']);
    }
};
