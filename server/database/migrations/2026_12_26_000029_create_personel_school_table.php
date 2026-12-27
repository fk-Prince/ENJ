<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personel_school', function (Blueprint $table) {
            $table->foreignId('personel_id')->constrained('personels', 'user_id')->cascadeOnDelete();
            $table->foreignId('school_id')->index()->constrained()->restrictOnDelete();
            $table->primary(['personel_id', 'school_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personel_school');
    }
};
