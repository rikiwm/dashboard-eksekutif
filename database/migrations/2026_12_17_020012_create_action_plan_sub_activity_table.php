<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('action_plan_sub_activity', function (Blueprint $table): void {
            $table->foreignUuid('action_plan_id')->constrained('action_plans')->cascadeOnDelete();
            $table->foreignUuid('sub_activity_id')->constrained('sub_activities')->cascadeOnDelete();
            $table->string('funding_source', 64)->default('APBD Murni');
            $table->decimal('allocated_budget', 18, 2)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->primary(['action_plan_id', 'sub_activity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('action_plan_sub_activity');
    }
};
