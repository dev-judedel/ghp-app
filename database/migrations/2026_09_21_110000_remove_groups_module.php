<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reverses 2026_09_21_100000_create_groups_table and
     * 2026_09_21_100001_add_group_id_to_members_table.
     *
     * The Groups/Employers module was removed at the project owner's
     * request — this system is used by a single organization, so a
     * multi-employer concept doesn't apply. Rather than editing or deleting
     * those two already-applied migrations (which would desync the
     * `migrations` table from the files on disk), this adds a proper
     * forward migration that undoes their schema changes. The
     * foreign-key-bearing column must be dropped before the referenced
     * table, or MySQL will reject the DROP TABLE.
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropConstrainedForeignId('group_id');
        });

        Schema::dropIfExists('groups');
    }

    /**
     * Recreates the schema (not the data) in case this removal is ever
     * reverted. Matches the original two migrations exactly.
     */
    public function down(): void
    {
        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('contact_person')->nullable();
            $table->string('contact_number')->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->date('effective_date')->nullable();
            $table->date('expiration_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('name');
            $table->index('is_active');
        });

        Schema::table('members', function (Blueprint $table) {
            $table->foreignId('group_id')->nullable()->after('department_id')->constrained('groups')->nullOnDelete();
        });
    }
};
