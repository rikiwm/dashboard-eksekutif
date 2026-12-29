<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sipd_nomenclatures', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('external_id')->nullable()->unique();
            $table->uuid('parent_id')->nullable()->index();
            $table->unsignedSmallInteger('fiscal_year')->index();
            $table->string('level', 20)->index();
            $table->string('code', 32);
            $table->string('urusan_code', 8)->nullable()->index();
            $table->string('bidang_code', 16)->nullable()->index();
            $table->text('name');
            $table->text('performance_desc')->nullable();
            $table->text('indicator_name')->nullable();
            $table->string('unit', 100)->nullable();
            $table->boolean('is_reguler_kabkota')->default(true)->index();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['fiscal_year', 'code']);
            $table->index(['fiscal_year', 'level', 'is_reguler_kabkota']);
            $table->index(['bidang_code', 'level']);
        });

        Schema::table('sipd_nomenclatures', function (Blueprint $table): void {
            $table->foreign('parent_id')
                ->references('id')
                ->on('sipd_nomenclatures')
                ->nullOnDelete();
        });

        Schema::table('agency_programs', function (Blueprint $table): void {
            $table->foreignUuid('sipd_nomenclature_id')
                ->nullable()
                ->after('id')
                ->constrained('sipd_nomenclatures')
                ->nullOnDelete();
        });

        Schema::table('activities', function (Blueprint $table): void {
            $table->foreignUuid('sipd_nomenclature_id')
                ->nullable()
                ->after('id')
                ->constrained('sipd_nomenclatures')
                ->nullOnDelete();
        });

        Schema::table('sub_activities', function (Blueprint $table): void {
            $table->foreignUuid('sipd_nomenclature_id')
                ->nullable()
                ->after('id')
                ->constrained('sipd_nomenclatures')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sub_activities', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('sipd_nomenclature_id');
        });

        Schema::table('activities', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('sipd_nomenclature_id');
        });

        Schema::table('agency_programs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('sipd_nomenclature_id');
        });

        Schema::dropIfExists('sipd_nomenclatures');
    }
};
