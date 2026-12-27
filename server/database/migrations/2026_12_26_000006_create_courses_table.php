<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('code', 30)->unique();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->decimal('units', 3, 1)->default(3);
            $table->string('cover_path')->nullable();
            // Turned off instead of deleted, so lessons, files and grades are kept.
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courses');
    }
};
