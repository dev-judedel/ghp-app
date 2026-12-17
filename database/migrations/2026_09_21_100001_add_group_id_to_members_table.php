<?php

use App\Support\UniqueCodeGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the new group_id relationship to members. Nullable + nullOnDelete
     * so this is purely additive — nothing about the existing
     * division_id/department_id assignment changes, and no existing member
     * row is broken by this migration.
     *
     * Every current member is backfilled onto one seeded default group (the
     * company itself, as its own first "employer group") so that pages built
     * for the new Groups module never have to handle "member with no group"
     * as their first-run experience. Members created after this migration
     * can be assigned to any group, including the default one.
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->foreignId('group_id')->nullable()->after('department_id')->constrained('groups')->nullOnDelete();
        });

        $defaultGroupId = DB::table('groups')->where('name', 'ALSC (Default Group)')->value('id');

        if ($defaultGroupId === null) {
            $defaultGroupId = DB::table('groups')->insertGetId([
                'code' => UniqueCodeGenerator::generate('groups', 'code', 'GRP-'),
                'name' => 'ALSC (Default Group)',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('members')->whereNull('group_id')->update(['group_id' => $defaultGroupId]);
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropConstrainedForeignId('group_id');
        });
    }
};
