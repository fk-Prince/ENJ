<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Staff: teachers, registrars and admins.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personels', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->enum('role', ['teacher', 'school_cashier', 'school_registrar', 'school_admin', 'super_admin'])->default('teacher')->index();
            $table->string('employee_number', 30)->unique();
            $table->date('birth_date')->nullable();
            $table->string('phone', 30)->nullable();
            $table->jsonb('current_address')->nullable();
            $table->jsonb('permanent_address')->nullable();
            $table->string('emergency_name', 150)->nullable();
            $table->string('emergency_relationship', 50)->nullable();
            $table->string('emergency_phone', 30)->nullable();
            $table->string('position', 100)->nullable();
            $table->enum('employment_type', ['full_time', 'part_time', 'contractual'])->nullable();
            $table->date('hired_on')->nullable();
            $table->enum('education', ['high_school', 'vocational', 'bachelor', 'master', 'doctorate'])->nullable();
            $table->string('specialization', 150)->nullable();
            $table->jsonb('certificates')->nullable();
            $table->jsonb('documents')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personels');
    }
};
