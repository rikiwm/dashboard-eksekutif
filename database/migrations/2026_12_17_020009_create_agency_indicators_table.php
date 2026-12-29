<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_indicators', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->constrained('agencies')->cascadeOnDelete();
            $table->foreignUuid('sub_activity_id')->nullable()->constrained('sub_activities')->nullOnDelete();
            $table->unsignedSmallInteger('fiscal_year')->default(2026);
            $table->string('code', 64);
            $table->string('name');
            $table->string('unit', 64)->default('%');
            $table->decimal('target_value', 18, 4)->default(100);
            $table->decimal('realized_value', 18, 4)->default(0);
            $table->decimal('achievement_pct', 6, 2)->default(0);
            $table->string('input_channel', 16)->default('import');
            $table->string('external_ref', 120)->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'fiscal_year', 'code']);
            $table->index(['agency_id', 'fiscal_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_indicators');
    }
};
