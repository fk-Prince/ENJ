<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('school_id')->index()->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->foreignId('teacher_id')->nullable()->index()->constrained('personels', 'user_id')->restrictOnDelete();
            $table->unsignedSmallInteger('max_students')->nullable();
            $table->timestamps();
            $table->unique(['course_id', 'term_id', 'school_id', 'code']);
            $table->unique(['id', 'course_id', 'term_id']);
        });

        // A student is in one class of a course each term, so they can take it again.
        Schema::create('enrollments', function (Blueprint $table) {
            $table->foreignId('student_id')->constrained('students', 'user_id')->cascadeOnDelete();
            $table->foreignId('course_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('term_id');
            $table->foreignId('class_id')->index();
            $table->dateTime('enrolled_at');
            $table->primary(['student_id', 'course_id', 'term_id']);
            $table->foreign(['class_id', 'course_id', 'term_id'])->references(['id', 'course_id', 'term_id'])->on('classes')->cascadeOnDelete();
        });

        // The newest class of each student in each course. Progress is about that one.
        DB::statement('create view current_enrollments as
            select distinct on (enrollments.student_id, enrollments.course_id) enrollments.*
            from enrollments join terms on terms.id = enrollments.term_id
            order by enrollments.student_id, enrollments.course_id, terms.starts_on desc, terms.id desc');
    }

    public function down(): void
    {
        DB::statement('drop view if exists current_enrollments');
        Schema::dropIfExists('enrollments');
        Schema::dropIfExists('classes');
    }
};
