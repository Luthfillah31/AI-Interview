<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('job_role_id')->constrained('job_roles')->cascadeOnDelete();
            $table->string('candidate_name');
            $table->string('candidate_email');
            $table->longText('resume_text')->nullable();
            $table->string('status')->default('pending')->index();
            $table->string('current_stage')->default('intro');
            $table->unsignedInteger('question_count')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interviews');
    }
};
