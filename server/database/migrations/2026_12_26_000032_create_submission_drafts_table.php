<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submission_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->index()->constrained('students', 'user_id')->cascadeOnDelete();
            $table->foreignId('term_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('file_id')->unique()->constrained()->restrictOnDelete();
            $table->dateTime('saved_at');
            $table->unique(['activity_id', 'student_id', 'term_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_drafts');
    }
};
