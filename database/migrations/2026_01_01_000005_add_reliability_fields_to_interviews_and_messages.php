<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interviews', function (Blueprint $table): void {
            $table->unsignedInteger('current_competency_index')->default(0)->after('question_count');
            $table->unsignedTinyInteger('followup_count')->default(0)->after('current_competency_index');
            $table->text('memory_summary')->nullable()->after('followup_count');
        });

        Schema::table('interview_messages', function (Blueprint $table): void {
            $table->string('client_turn_id', 64)->nullable()->after('latency_ms');
            $table->boolean('is_flagged_injection')->default(false)->after('client_turn_id');
            $table->unique(['interview_id', 'client_turn_id']);
        });
    }

    public function down(): void
    {
        Schema::table('interview_messages', function (Blueprint $table): void {
            $table->dropUnique(['interview_id', 'client_turn_id']);
            $table->dropColumn(['client_turn_id', 'is_flagged_injection']);
        });

        Schema::table('interviews', function (Blueprint $table): void {
            $table->dropColumn(['current_competency_index', 'followup_count', 'memory_summary']);
        });
    }
};
