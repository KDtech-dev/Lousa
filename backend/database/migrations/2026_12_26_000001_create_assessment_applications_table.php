<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teacher_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assessment_id')->constrained()->restrictOnDelete();
            $table->json('snapshot');
            $table->char('code', 8)->unique();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedSmallInteger('duration_minutes');
            $table->enum('attempt_mode', ['single', 'multiple'])->default('single');
            $table->enum('status', ['published', 'closed'])->default('published');
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
            $table->index(['teacher_id', 'status', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_applications');
    }
};
