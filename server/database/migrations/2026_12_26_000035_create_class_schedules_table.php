<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->index()->constrained('classes')->cascadeOnDelete();
            $table->unsignedTinyInteger('day');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->foreignId('room_id')->nullable()->index()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_schedules');
    }
};
