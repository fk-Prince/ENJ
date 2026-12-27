<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_drafts', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->unsignedTinyInteger('step')->default(1);
            $table->jsonb('data');
            $table->string('logo_path')->nullable();
            $table->jsonb('documents')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_drafts');
    }
};
