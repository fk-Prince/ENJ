<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('school_id')->index()->constrained()->restrictOnDelete();
            $table->string('student_number', 30)->unique();
            $table->enum('level', ['senior_high', 'college', 'tech_voc'])->index();
            $table->unsignedTinyInteger('year_level')->nullable();
            $table->date('birth_date')->nullable();
            $table->enum('sex', ['male', 'female'])->nullable();
            $table->jsonb('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('personal_email')->nullable();
            $table->string('lrn', 12)->nullable()->unique();
            $table->string('guardian_name', 150)->nullable();
            $table->string('guardian_relationship', 50)->nullable();
            $table->string('guardian_phone', 30)->nullable();
            $table->text('microsoft_password')->nullable();
            $table->timestamps();
        });

        Schema::create('guardian_student', function (Blueprint $table) {
            $table->foreignId('guardian_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('student_id')->index()->constrained('students', 'user_id')->cascadeOnDelete();
            $table->enum('relationship', ['mother', 'father', 'guardian']);
            $table->primary(['guardian_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guardian_student');
        Schema::dropIfExists('students');
    }
};
