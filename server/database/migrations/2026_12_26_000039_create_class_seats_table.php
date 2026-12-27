<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_seats', function (Blueprint $table) {
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('room_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->index()->constrained('students', 'user_id')->cascadeOnDelete();
            $table->string('chair', 7);
            $table->primary(['class_id', 'room_id', 'student_id']);
            $table->unique(['class_id', 'room_id', 'chair']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_seats');
    }
};
