<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_flagship_program', function (Blueprint $table): void {
            $table->foreignUuid('flagship_program_id')->constrained('flagship_programs')->cascadeOnDelete();
            $table->foreignUuid('agency_id')->constrained('agencies')->cascadeOnDelete();
            $table->string('role', 32)->default('supporting');
            $table->timestamps();

            $table->primary(['flagship_program_id', 'agency_id']);
        });

        Schema::create('agency_program_activation', function (Blueprint $table): void {
            $table->foreignUuid('program_activation_id')->constrained('program_activations')->cascadeOnDelete();
            $table->foreignUuid('agency_id')->constrained('agencies')->cascadeOnDelete();
            $table->string('role', 32)->default('supporting');
            $table->timestamps();

            $table->primary(['program_activation_id', 'agency_id']);
        });

        Schema::table('action_plans', function (Blueprint $table): void {
            $table->foreignUuid('agency_id')
                ->nullable()
                ->after('program_activation_id')
                ->constrained('agencies')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('action_plans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('agency_id');
        });

        Schema::dropIfExists('agency_program_activation');
        Schema::dropIfExists('agency_flagship_program');
    }
};
