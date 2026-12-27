<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('name', 150)->unique();
            $table->string('code', 20)->unique();
            $table->enum('level', ['senior_high', 'college', 'tech_voc']);
            $table->unsignedTinyInteger('years');
            $table->unsignedTinyInteger('max_units')->default(24);
            $table->decimal('enrollment_fee', 10, 2)->nullable();
            $table->decimal('miscellaneous_fee', 10, 2)->nullable();
            $table->decimal('price_per_exam', 10, 2)->nullable();
            $table->unsignedTinyInteger('exams_per_term')->nullable();
            $table->decimal('price_per_term', 10, 2)->nullable();
            $table->decimal('price_per_year', 10, 2)->nullable();
            $table->decimal('price_whole', 10, 2)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programs');
    }
};
