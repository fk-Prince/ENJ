<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// School years or semesters. Each class is in one.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terms', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('name', 50)->unique();
            $table->date('starts_on')->index();
            $table->date('ends_on');
            // In a closed term nobody enrolls or hands in anymore. Everything stays there to look at.
            $table->boolean('is_open')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terms');
    }
};
