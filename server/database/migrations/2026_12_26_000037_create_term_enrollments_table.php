<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('term_enrollments', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('student_id')->nullable()->constrained('students', 'user_id')->cascadeOnDelete();
            $table->foreignId('term_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('school_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('program_id')->index()->constrained()->restrictOnDelete();
            $table->enum('student_type', ['new', 'old', 'returnee', 'transferee']);
            $table->unsignedTinyInteger('year_level')->nullable();
            $table->enum('status', ['draft', 'pending', 'returned', 'approved', 'paid', 'enrolled'])->default('draft')->index();
            $table->unsignedTinyInteger('step')->default(1);
            $table->jsonb('info')->nullable();
            $table->jsonb('previous_school')->nullable();
            $table->enum('academic_status', ['regular', 'irregular'])->nullable();
            $table->string('section', 30)->nullable();
            $table->string('override_reason', 500)->nullable();
            $table->jsonb('documents')->nullable();
            $table->jsonb('to_follow')->nullable();
            $table->string('return_note', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->decimal('enrollment_fee', 10, 2)->nullable();
            $table->decimal('miscellaneous_fee', 10, 2)->nullable();
            $table->enum('price_plan', ['exam', 'term', 'year', 'whole'])->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->unsignedTinyInteger('exams')->nullable();
            $table->foreignId('covered_by_id')->nullable()->index()->constrained('term_enrollments')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('enrolled_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('enrolled_at')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'term_id']);
        });

        Schema::create('term_enrollment_classes', function (Blueprint $table) {
            $table->foreignId('term_enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->index()->constrained('classes')->cascadeOnDelete();
            $table->primary(['term_enrollment_id', 'class_id']);
        });

        Schema::create('credited_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->index()->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('grade', 20);
            $table->decimal('units', 3, 1);
            $table->unique(['term_enrollment_id', 'course_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credited_subjects');
        Schema::dropIfExists('term_enrollment_classes');
        Schema::dropIfExists('term_enrollments');
    }
};
