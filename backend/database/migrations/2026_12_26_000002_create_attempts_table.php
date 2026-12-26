<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('assessment_applications')->restrictOnDelete();
            // Typed by the student and deliberately not unique: names may repeat.
            $table->string('participant_name', 120);
            $table->char('token_hash', 64)->unique();
            $table->dateTime('started_at');
            $table->dateTime('deadline_at');
            $table->dateTime('ended_at')->nullable();
            $table->enum('status', ['in_progress', 'submitted', 'abandoned', 'expired'])->default('in_progress');
            $table->timestamps();
            $table->index(['application_id', 'participant_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attempts');
    }
};
