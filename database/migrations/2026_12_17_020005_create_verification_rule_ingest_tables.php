<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evidences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('evidenceable_type', 64); // action_plan|indicator_achievement|field_visit
            $table->uuid('evidenceable_id');
            $table->string('category', 32); // before|progress|after|document|survey_report|video|link
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('external_url')->nullable();
            $table->string('sha256_hash', 64)->nullable()->index();
            $table->string('perceptual_hash', 64)->nullable()->index();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->string('verification_status', 32)->default('pending'); // pending|valid|needs_clarification|rejected
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['evidenceable_type', 'evidenceable_id'], 'evidences_morph_idx');
            $table->index(['verification_status', 'created_at']);
        });

        Schema::create('evidence_checks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('evidence_id')->constrained('evidences')->cascadeOnDelete();
            $table->string('check_type', 32); // geotag|timestamp|duplicate|completeness
            $table->boolean('passed');
            $table->string('severity', 16)->default('info'); // info|warning|critical
            $table->jsonb('detail')->default('{}');
            $table->timestamps();

            $table->index(['evidence_id', 'check_type']);
        });

        Schema::create('verification_cycles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedSmallInteger('fiscal_year');
            $table->string('period', 16); // Q1|Q2|Q3|Q4
            $table->date('input_deadline');
            $table->date('desk_review_deadline');
            $table->date('field_visit_deadline');
            $table->unsignedInteger('quota_progul')->default(10);
            $table->unsignedInteger('quota_opd_activity')->default(5);
            $table->unsignedInteger('quota_public_service')->default(5);
            $table->unsignedSmallInteger('risk_ratio_pct')->default(70);
            $table->string('status', 24)->default('open'); // open|desk_review|field_visit|closed
            $table->timestamps();

            $table->unique(['fiscal_year', 'period']);
        });

        Schema::create('field_visits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('verification_cycle_id')->nullable()->constrained('verification_cycles')->nullOnDelete();
            $table->string('visit_mode', 16)->default('quarterly'); // quarterly|dynamic
            $table->string('target_type', 32); // action_plan|indicator_achievement|sub_activity|public_service
            $table->uuid('target_id');
            $table->foreignId('verifier_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('selection_reason', 32); // risk|random|rule_trigger|executive_request
            $table->decimal('risk_score', 5, 2)->default(0);
            $table->date('scheduled_date')->nullable();
            $table->timestamp('visited_at')->nullable();
            $table->decimal('checkin_latitude', 10, 7)->nullable();
            $table->decimal('checkin_longitude', 10, 7)->nullable();
            $table->boolean('geofence_valid')->nullable();
            $table->jsonb('checklist_result')->nullable();
            $table->string('result', 24)->default('pending'); // pending|sesuai|sebagian|tidak_sesuai
            $table->decimal('verified_value', 18, 4)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['target_type', 'target_id']);
            $table->index(['visit_mode', 'result']);
        });

        Schema::create('rule_definitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 24)->unique(); // R-POL-01 .. R-DAT-02
            $table->string('module', 32);
            $table->string('name');
            $table->text('description');
            $table->string('severity', 16); // low|medium|high|critical
            $table->boolean('is_active')->default(true);
            $table->boolean('is_shadow_mode')->default(false);
            $table->jsonb('thresholds')->default('{}');
            $table->text('recommendation_template');
            $table->timestamps();

            $table->index(['module', 'is_active']);
        });

        Schema::create('findings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('rule_definition_id')->constrained('rule_definitions')->cascadeOnDelete();
            $table->string('subject_type', 64);
            $table->uuid('subject_id');
            $table->foreignUuid('agency_id')->nullable()->constrained('agencies')->nullOnDelete();
            $table->string('severity', 16); // low|medium|high|critical
            $table->string('status', 24)->default('open'); // open|clarified|validated|escalated|closed
            $table->string('title');
            $table->text('recommendation');
            $table->jsonb('context')->default('{}');
            $table->decimal('impact_score', 8, 2)->default(0);
            $table->timestamp('due_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['rule_definition_id', 'subject_type', 'subject_id', 'status'], 'findings_dedupe_idx');
            $table->index(['status', 'severity', 'impact_score']);
        });

        Schema::create('finding_responses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('finding_id')->constrained('findings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('action_type', 32); // clarification|validation_approve|validation_reject|executive_directive
            $table->text('message');
            $table->timestamps();
        });

        Schema::create('data_sources', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 48)->unique();
            $table->string('name');
            $table->string('module', 32);
            $table->string('active_channel', 16)->default('import'); // manual|import|api
            $table->unsignedInteger('freshness_sla_hours')->default(24);
            $table->timestamp('last_synced_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->jsonb('config')->default('{}');
            $table->timestamps();
        });

        Schema::create('sync_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('data_source_id')->constrained('data_sources')->cascadeOnDelete();
            $table->string('channel', 16); // import|api
            $table->string('status', 24)->default('running'); // running|completed|failed
            $table->unsignedInteger('records_total')->default(0);
            $table->unsignedInteger('records_ok')->default(0);
            $table->unsignedInteger('records_quarantined')->default(0);
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('error_summary')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('staging_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('sync_run_id')->constrained('sync_runs')->cascadeOnDelete();
            $table->string('external_ref', 120)->nullable();
            $table->jsonb('raw_payload');
            $table->string('status', 24)->default('pending'); // pending|processed|quarantined
            $table->jsonb('validation_errors')->nullable();
            $table->timestamps();

            $table->index(['sync_run_id', 'status']);
        });

        Schema::create('code_mappings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('source_code', 48);
            $table->string('entity_type', 32); // agency|program|district
            $table->string('external_code', 100);
            $table->uuid('internal_id');
            $table->timestamps();

            $table->unique(['source_code', 'entity_type', 'external_code']);
        });

        Schema::create('system_settings', function (Blueprint $table): void {
            $table->string('key', 100)->primary();
            $table->jsonb('value');
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('code_mappings');
        Schema::dropIfExists('staging_records');
        Schema::dropIfExists('sync_runs');
        Schema::dropIfExists('data_sources');
        Schema::dropIfExists('finding_responses');
        Schema::dropIfExists('findings');
        Schema::dropIfExists('rule_definitions');
        Schema::dropIfExists('field_visits');
        Schema::dropIfExists('verification_cycles');
        Schema::dropIfExists('evidence_checks');
        Schema::dropIfExists('evidences');
    }
};
