<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table): void {
            $table->uuid('external_uuid')->nullable()->unique()->after('id');
            $table->string('satker_code', 32)->nullable()->index()->after('code');
            $table->text('address')->nullable()->after('type');
            $table->boolean('is_blud')->default(false)->after('address');
        });

        Schema::create('agency_units', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('external_uuid')->nullable()->unique();
            $table->foreignUuid('agency_id')->constrained('agencies')->cascadeOnDelete();
            $table->uuid('parent_id')->nullable()->index();
            $table->string('satker_code', 32)->nullable()->index();
            $table->string('code', 64)->unique();
            $table->string('name');
            $table->string('type', 32)->index();
            $table->text('address')->nullable();
            $table->boolean('is_blud')->default(false);
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['agency_id', 'type']);
        });

        Schema::table('agency_units', function (Blueprint $table): void {
            $table->foreign('parent_id')
                ->references('id')
                ->on('agency_units')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_units');

        Schema::table('agencies', function (Blueprint $table): void {
            $table->dropColumn(['external_uuid', 'satker_code', 'address', 'is_blud']);
        });
    }
};
