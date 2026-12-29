<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('flagship_programs', function (Blueprint $table): void {
            $table->uuid('external_uuid')->nullable()->unique()->after('id');
            $table->unsignedInteger('external_id')->nullable()->unique()->after('external_uuid');
            $table->unsignedSmallInteger('start_year')->default(2025)->after('fiscal_year');
            $table->unsignedSmallInteger('end_year')->default(2029)->after('start_year');
            $table->unsignedSmallInteger('sort_order')->default(0)->index()->after('end_year');
        });

        Schema::create('program_activations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('external_uuid')->nullable()->unique();
            $table->unsignedInteger('external_id')->nullable()->unique();
            $table->foreignUuid('flagship_program_id')->constrained('flagship_programs')->cascadeOnDelete();
            $table->foreignUuid('agency_id')->nullable()->constrained('agencies')->nullOnDelete();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['flagship_program_id', 'sort_order']);
        });

        Schema::table('action_plans', function (Blueprint $table): void {
            $table->foreignUuid('program_activation_id')
                ->nullable()
                ->after('flagship_program_id')
                ->constrained('program_activations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('action_plans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('program_activation_id');
        });

        Schema::dropIfExists('program_activations');

        Schema::table('flagship_programs', function (Blueprint $table): void {
            $table->dropColumn(['external_uuid', 'external_id', 'start_year', 'end_year', 'sort_order']);
        });
    }
};
