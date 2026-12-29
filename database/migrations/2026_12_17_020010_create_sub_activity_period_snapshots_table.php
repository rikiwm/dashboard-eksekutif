<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sub_activity_period_snapshots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('sub_activity_id')->constrained('sub_activities')->cascadeOnDelete();
            $table->unsignedSmallInteger('fiscal_year')->default(2026);
            $table->string('period', 16); // Q1|Q2|Q3|Q4
            $table->decimal('planned_pct', 5, 2)->default(0);
            $table->decimal('financial_pct', 5, 2)->default(0);
            $table->decimal('physical_pct', 5, 2)->default(0);
            $table->decimal('verified_physical_pct', 5, 2)->nullable();
            $table->boolean('is_locked')->default(false);
            $table->timestamps();

            $table->unique(['sub_activity_id', 'fiscal_year', 'period'], 'sub_act_period_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_activity_period_snapshots');
    }
};
