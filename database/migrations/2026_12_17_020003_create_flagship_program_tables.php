<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flagship_programs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 50)->unique();
            $table->unsignedSmallInteger('fiscal_year');
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignUuid('lead_agency_id')->constrained('agencies')->restrictOnDelete();
            $table->foreignUuid('pic_position_id')->nullable()->constrained('positions')->nullOnDelete();
            $table->string('status', 24)->default('draft'); // draft|submitted|active|suspended|completed
            $table->decimal('budget_ceiling', 18, 2)->default(0);
            $table->decimal('reported_progress_pct', 5, 2)->default(0);
            $table->decimal('verified_progress_pct', 5, 2)->default(0);
            $table->decimal('confidence_score', 5, 2)->default(0);
            $table->string('verification_status', 32)->default('reported'); // verified_field|verified_doc|reported|needs_clarification|mismatch
            $table->timestamp('activated_at')->nullable();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('activation_note')->nullable();
            $table->boolean('is_public_published')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['fiscal_year', 'status']);
            $table->index(['lead_agency_id', 'fiscal_year']);
            $table->index(['is_public_published', 'verification_status']);
        });

        Schema::create('flagship_program_policy', function (Blueprint $table): void {
            $table->foreignUuid('flagship_program_id')->constrained('flagship_programs')->cascadeOnDelete();
            $table->foreignUuid('policy_document_id')->constrained('policy_documents')->cascadeOnDelete();
            $table->primary(['flagship_program_id', 'policy_document_id']);
        });

        Schema::create('action_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('flagship_program_id')->constrained('flagship_programs')->cascadeOnDelete();
            $table->foreignUuid('pic_position_id')->nullable()->constrained('positions')->nullOnDelete();
            $table->uuid('sub_activity_id')->nullable()->index();
            $table->string('title');
            $table->text('description')->nullable();
            $table->boolean('is_physical')->default(true);
            $table->string('location_name')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('weight_pct', 5, 2)->default(0);
            $table->date('start_date');
            $table->date('due_date');
            $table->decimal('reported_progress_pct', 5, 2)->default(0);
            $table->decimal('verified_progress_pct', 5, 2)->default(0);
            $table->string('status', 24)->default('not_started'); // not_started|in_progress|completed|delayed
            $table->string('verification_status', 32)->default('reported'); // verified_field|verified_doc|reported|needs_clarification|mismatch
            $table->timestamp('last_reported_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['flagship_program_id', 'status']);
            $table->index(['flagship_program_id', 'verification_status']);
        });

        Schema::create('program_indicators', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('flagship_program_id')->constrained('flagship_programs')->cascadeOnDelete();
            $table->string('level', 16); // output|outcome|impact
            $table->string('code', 50);
            $table->string('name');
            $table->text('operational_definition')->nullable();
            $table->string('unit', 64);
            $table->string('direction', 24)->default('higher_better'); // higher_better|lower_better
            $table->string('aggregation_method', 24)->default('cumulative'); // cumulative|average|last
            $table->text('measurement_method')->nullable();
            $table->decimal('max_performance_cap', 5, 2)->default(120);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['flagship_program_id', 'code']);
            $table->index(['flagship_program_id', 'level']);
        });

        Schema::create('indicator_targets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('program_indicator_id')->constrained('program_indicators')->cascadeOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('period', 16); // Q1|Q2|Q3|Q4|ANNUAL
            $table->decimal('target_value', 18, 4);
            $table->boolean('is_locked')->default(false);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('revision_reason')->nullable();
            $table->timestamps();

            $table->unique(['program_indicator_id', 'fiscal_year', 'version', 'period'], 'indicator_targets_unique_period');
        });

        Schema::create('indicator_achievements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('program_indicator_id')->constrained('program_indicators')->cascadeOnDelete();
            $table->foreignUuid('indicator_target_id')->constrained('indicator_targets')->restrictOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->string('period', 16); // Q1|Q2|Q3|Q4|ANNUAL
            $table->decimal('reported_value', 18, 4);
            $table->decimal('verified_value', 18, 4)->nullable();
            $table->decimal('reported_performance_pct', 6, 2)->default(0);
            $table->decimal('verified_performance_pct', 6, 2)->nullable();
            $table->jsonb('survey_metadata')->nullable(); // lembaga, sample_size, survey_date, survey_name utk IKM
            $table->string('approval_status', 32)->default('draft'); // draft|submitted|approved_opd|desk_reviewed|verified_doc|verified_field|needs_clarification|mismatch
            $table->string('input_channel', 16)->default('manual'); // manual|import|api
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by_opd')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_opd_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['program_indicator_id', 'fiscal_year', 'period'], 'indicator_achievements_unique_period');
            $table->index(['fiscal_year', 'period', 'approval_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indicator_achievements');
        Schema::dropIfExists('indicator_targets');
        Schema::dropIfExists('program_indicators');
        Schema::dropIfExists('action_plans');
        Schema::dropIfExists('flagship_program_policy');
        Schema::dropIfExists('flagship_programs');
    }
};
