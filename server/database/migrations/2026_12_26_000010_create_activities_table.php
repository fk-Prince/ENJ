<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('course_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('file_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('type', 20)->default('activity');
            $table->string('title', 150);
            $table->text('instructions')->nullable();
            $table->unsignedSmallInteger('position')->default(1);
            // Empty when there is nothing to hand in.
            $table->unsignedSmallInteger('max_score')->nullable();
            $table->unsignedSmallInteger('max_submissions')->default(2);
            $table->unsignedSmallInteger('time_limit')->nullable();
            $table->timestamps();
        });

        // What each class gets. The section itself is added once, in a module of the course.
        Schema::create('class_activities', function (Blueprint $table) {
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('activity_id')->index()->constrained()->cascadeOnDelete();
            // Empty while the teacher prepares it: the students of the class don't see it yet.
            $table->dateTime('given_at')->nullable();
            // Empty when there is nothing to hand in.
            $table->dateTime('due_at')->nullable()->index();
            $table->boolean('allow_late')->default(true);
            $table->primary(['class_id', 'activity_id']);
        });

        // Students who finished a handout or text. The others are finished by handing in.
        Schema::create('activity_completions', function (Blueprint $table) {
            $table->foreignId('student_id')->constrained('students', 'user_id')->cascadeOnDelete();
            $table->foreignId('activity_id')->index()->constrained()->cascadeOnDelete();
            // Someone who takes the course again does it again.
            $table->foreignId('term_id')->index()->constrained()->cascadeOnDelete();
            $table->dateTime('completed_at');
            $table->primary(['student_id', 'activity_id', 'term_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_completions');
        Schema::dropIfExists('class_activities');
        Schema::dropIfExists('activities');
    }
};
