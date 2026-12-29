<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agencies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->string('short_name', 80);
            $table->string('type', 32)->default('dinas'); // dinas|badan|kecamatan|sekretariat|inspektorat|upt
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['type', 'is_active']);
        });

        Schema::create('positions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->constrained('agencies')->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('title');
            $table->string('echelon', 20)->nullable();
            $table->boolean('is_vacant')->default(false);
            $table->boolean('is_acting_plt')->default(false);
            $table->date('acting_since')->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'code']);
            $table->index(['agency_id', 'is_vacant', 'is_acting_plt']);
        });

        Schema::create('officials', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->nullable()->constrained('agencies')->nullOnDelete();
            $table->foreignUuid('position_id')->nullable()->constrained('positions')->nullOnDelete();
            $table->string('nip', 32)->nullable()->unique();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->boolean('is_active')->default(true);
            $table->date('appointed_at')->nullable();
            $table->date('ended_at')->nullable();
            $table->timestamps();

            $table->index(['position_id', 'is_active']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignUuid('agency_id')->nullable()->after('id')->constrained('agencies')->nullOnDelete();
            $table->foreignUuid('position_id')->nullable()->after('agency_id')->constrained('positions')->nullOnDelete();
            $table->foreignUuid('official_id')->nullable()->after('position_id')->constrained('officials')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('official_id');
            $table->dropConstrainedForeignId('position_id');
            $table->dropConstrainedForeignId('agency_id');
        });

        Schema::dropIfExists('officials');
        Schema::dropIfExists('positions');
        Schema::dropIfExists('agencies');
    }
};
