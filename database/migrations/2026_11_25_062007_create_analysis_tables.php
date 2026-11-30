<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analysis_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->string('prompt_version', 40);
            $table->string('model', 80)->nullable();
            $table->string('thinking_level', 10)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('thinking_tokens')->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->unsignedTinyInteger('repair_attempts')->default(0);
            $table->string('suggested_title', 150)->nullable();
            $table->text('summary')->nullable();
            $table->json('uncertainties')->nullable();
            $table->json('warnings')->nullable();
            $table->string('error_message', 500)->nullable();
            $table->json('validation_errors')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'created_at']);
        });

        Schema::create('requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('analysis_run_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description');
            $table->string('kind', 20);
            $table->string('status', 20)->default('not_started');
            $table->string('origin', 20);
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('document_chunk_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_section')->nullable();
            $table->unsignedSmallInteger('source_page')->nullable();
            $table->text('evidence_quote')->nullable();
            $table->boolean('evidence_verified')->default(false);
            $table->string('confidence', 10)->nullable();
            $table->timestamps();

            $table->index(['project_id', 'status']);
        });

        Schema::create('deadlines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('analysis_run_id')->nullable()->constrained()->nullOnDelete();
            $table->string('label');
            $table->string('date_text')->nullable();
            $table->date('due_date')->nullable();
            $table->boolean('is_ambiguous')->default(true);
            $table->string('origin', 20);
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('document_chunk_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('source_page')->nullable();
            $table->text('evidence_quote')->nullable();
            $table->boolean('evidence_verified')->default(false);
            $table->timestamps();

            $table->index(['project_id', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deadlines');
        Schema::dropIfExists('requirements');
        Schema::dropIfExists('analysis_runs');
    }
};
