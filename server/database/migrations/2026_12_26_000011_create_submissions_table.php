<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->index()->constrained('students', 'user_id')->cascadeOnDelete();
            // Someone who takes the course again hands in again.
            $table->foreignId('term_id')->index()->constrained()->restrictOnDelete();
            // A quiz has answers instead, see quiz_answers.
            $table->foreignId('file_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->dateTime('submitted_at');
            $table->decimal('score', 5, 2)->nullable();
            $table->text('feedback')->nullable();
            $table->timestamp('graded_at')->nullable();
            $table->unique(['activity_id', 'student_id', 'term_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submissions');
    }
};
