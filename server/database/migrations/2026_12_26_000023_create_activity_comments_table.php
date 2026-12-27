<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a student and their teacher write to each other about a section. One conversation per section, student and term.
        Schema::create('activity_comments', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            // Whose conversation it is, also when the teacher writes.
            $table->foreignId('student_id')->index()->constrained('students', 'user_id')->cascadeOnDelete();
            $table->foreignId('term_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->index()->constrained('users')->cascadeOnDelete();
            // Empty when there are only files.
            $table->text('body')->nullable();
            $table->timestamps();
            $table->index(['activity_id', 'student_id', 'term_id']);
        });

        // Documents, pictures, voice recordings, audio and video in a comment. The files themselves are in files.
        Schema::create('comment_files', function (Blueprint $table) {
            $table->foreignId('comment_id')->constrained('activity_comments')->cascadeOnDelete();
            $table->foreignId('file_id')->index()->constrained()->cascadeOnDelete();
            $table->primary(['comment_id', 'file_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comment_files');
        Schema::dropIfExists('activity_comments');
    }
};
