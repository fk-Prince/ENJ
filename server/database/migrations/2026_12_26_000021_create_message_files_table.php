<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Pictures, voice recordings, audio and video in a message. The files themselves are in files.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_files', function (Blueprint $table) {
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('file_id')->index()->constrained()->cascadeOnDelete();
            $table->primary(['message_id', 'file_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_files');
    }
};
