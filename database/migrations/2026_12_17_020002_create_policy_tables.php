<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('policy_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('document_type', 24); // perwako|sk|juknis|se
            $table->string('number', 100);
            $table->string('title');
            $table->date('issued_date');
            $table->date('effective_until')->nullable();
            $table->string('status', 24)->default('active'); // active|expired|revoked
            $table->text('summary')->nullable();
            $table->string('input_channel', 16)->default('manual'); // manual|import|api
            $table->string('external_ref', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['document_type', 'number']);
            $table->index(['status', 'effective_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('policy_documents');
    }
};
