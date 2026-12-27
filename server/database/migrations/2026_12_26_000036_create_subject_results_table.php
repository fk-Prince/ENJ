<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subject_results', function (Blueprint $table) {
            $table->foreignId('student_id')->constrained('students', 'user_id')->cascadeOnDelete();
            $table->foreignId('course_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->index()->constrained()->restrictOnDelete();
            $table->enum('result', ['passed', 'failed']);
            $table->foreignId('recorded_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->primary(['student_id', 'course_id', 'term_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subject_results');
    }
};
