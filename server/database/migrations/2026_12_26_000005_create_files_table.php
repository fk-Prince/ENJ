<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('uploaded_by')->index()->constrained('users')->restrictOnDelete();
            $table->string('name');
            $table->string('path')->unique();
            $table->string('mime_type', 150);
            $table->unsignedBigInteger('size_bytes');
            $table->timestamps();
        });

        Schema::create('locker_items', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('file_id')->index()->constrained()->cascadeOnDelete();
            $table->dateTime('added_at');
            $table->primary(['user_id', 'file_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locker_items');
        Schema::dropIfExists('files');
    }
};
