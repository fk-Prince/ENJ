<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** When someone last opened a course (no activity) or a section in it. One row for each person and page. */
    public function up(): void
    {
        Schema::create('course_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('activity_id')->nullable()->index()->constrained()->cascadeOnDelete();
            $table->dateTime('viewed_at');
            $table->unique(['user_id', 'course_id', 'activity_id'])->nullsNotDistinct();
            $table->index(['course_id', 'viewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_views');
    }
};
