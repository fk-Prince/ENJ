<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('activity_id')->index()->constrained()->cascadeOnDelete();
            $table->text('text');
            $table->unsignedSmallInteger('position');
        });

        // Multiple choice: A, B, C and so on, one of them right. Matching: only the right answer.
        Schema::create('quiz_choices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->index()->constrained()->cascadeOnDelete();
            // Empty for an extra wrong answer in the box of a matching quiz.
            $table->foreignId('question_id')->nullable()->index()->constrained('quiz_questions')->cascadeOnDelete();
            $table->string('text', 200);
            $table->boolean('is_correct');
            $table->unsignedSmallInteger('position');
        });

        // What a student chose. A question they left open has a row without a choice.
        Schema::create('quiz_answers', function (Blueprint $table) {
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->index()->constrained('quiz_questions')->cascadeOnDelete();
            $table->foreignId('choice_id')->nullable()->index()->constrained('quiz_choices')->cascadeOnDelete();
            $table->primary(['submission_id', 'question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_answers');
        Schema::dropIfExists('quiz_choices');
        Schema::dropIfExists('quiz_questions');
    }
};
