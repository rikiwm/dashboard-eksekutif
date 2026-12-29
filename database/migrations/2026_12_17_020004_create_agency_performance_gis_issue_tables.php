<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_programs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->constrained('agencies')->cascadeOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->string('code', 64);
            $table->string('name');
            $table->decimal('budget_ceiling', 18, 2)->default(0);
            $table->string('input_channel', 16)->default('import'); // manual|import|api
            $table->string('external_ref', 120)->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'fiscal_year', 'code']);
        });

        Schema::create('activities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_program_id')->constrained('agency_programs')->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('name');
            $table->decimal('budget_ceiling', 18, 2)->default(0);
            $table->timestamps();

            $table->unique(['agency_program_id', 'code']);
        });

        Schema::create('sub_activities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->foreignUuid('agency_id')->constrained('agencies')->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('name');
            $table->decimal('budget_ceiling', 18, 2)->default(0);
            $table->decimal('budget_realized', 18, 2)->default(0);
            $table->decimal('financial_pct', 5, 2)->default(0);
            $table->decimal('physical_pct', 5, 2)->default(0);
            $table->decimal('verified_physical_pct', 5, 2)->nullable();
            $table->decimal('planned_pct', 5, 2)->default(0);
            $table->string('verification_status', 32)->default('reported');
            $table->string('input_channel', 16)->default('import');
            $table->string('external_ref', 120)->nullable();
            $table->timestamps();

            $table->index(['agency_id', 'verification_status']);
        });

        Schema::create('public_services', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->constrained('agencies')->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('name');
            $table->unsignedInteger('sla_minutes')->default(60);
            $table->unsignedInteger('avg_completion_minutes')->default(0);
            $table->unsignedInteger('monthly_volume')->default(0);
            $table->unsignedInteger('complaint_count')->default(0);
            $table->decimal('satisfaction_score', 5, 2)->nullable();
            $table->unsignedInteger('verified_sla_minutes')->nullable();
            $table->string('verification_status', 32)->default('reported');
            $table->string('input_channel', 16)->default('import');
            $table->timestamps();

            $table->unique(['agency_id', 'code']);
        });

        Schema::create('geo_features', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('layer', 32); // batas_wilayah|zona_nilai_tanah|aset_tanah|objek_pajak|kantong_parkir|potensi_pad|potensi_bencana
            $table->string('code', 64)->nullable();
            $table->string('name');
            $table->string('district', 80)->nullable();
            $table->string('subdistrict', 80)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->jsonb('properties')->default('{}');
            $table->timestamp('data_updated_at')->nullable();
            $table->string('input_channel', 16)->default('import');
            $table->timestamps();

            $table->index(['layer', 'district']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE geo_features ADD COLUMN geometry geometry(Geometry, 4326)');
            DB::statement('CREATE INDEX geo_features_geometry_gist ON geo_features USING GIST (geometry)');
        }

        Schema::create('public_issues', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('source', 24); // sp4n_lapor|social_media|opd_channel
            $table->string('external_ref', 120)->nullable();
            $table->string('title');
            $table->text('description');
            $table->string('category', 64);
            $table->string('sentiment', 16)->default('neutral'); // positive|neutral|negative
            $table->foreignUuid('agency_id')->nullable()->constrained('agencies')->nullOnDelete();
            $table->foreignUuid('flagship_program_id')->nullable()->constrained('flagship_programs')->nullOnDelete();
            $table->foreignUuid('public_service_id')->nullable()->constrained('public_services')->nullOnDelete();
            $table->string('district', 80)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('status', 24)->default('open'); // open|in_progress|resolved|reopened
            $table->timestamp('reported_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('sla_due_at')->nullable();
            $table->string('input_channel', 16)->default('import');
            $table->timestamps();

            $table->unique(['source', 'external_ref']);
            $table->index(['source', 'status', 'reported_at']);
            $table->index(['flagship_program_id', 'sentiment']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_issues');
        Schema::dropIfExists('geo_features');
        Schema::dropIfExists('public_services');
        Schema::dropIfExists('sub_activities');
        Schema::dropIfExists('activities');
        Schema::dropIfExists('agency_programs');
    }
};
