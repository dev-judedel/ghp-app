<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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

    public function down(): void
    {
        Schema::dropIfExists('member_contributions');
    }
};
