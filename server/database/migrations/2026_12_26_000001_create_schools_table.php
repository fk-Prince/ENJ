<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schools', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('name', 150)->unique();
            $table->string('code', 20)->unique();
            $table->enum('status', ['active', 'opening_soon', 'inactive'])->default('active');
            $table->jsonb('levels')->nullable();
            $table->string('province', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('barangay', 100)->nullable();
            $table->string('street')->nullable();
            $table->string('zip_code', 4)->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->unsignedSmallInteger('floors_count')->nullable();
            $table->decimal('floor_area', 8, 2)->nullable();
            $table->unsignedSmallInteger('rooms_count')->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->foreignId('head_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->enum('building', ['owned', 'leased'])->nullable();
            $table->date('lease_ends_on')->nullable();
            $table->string('deped_school_id', 6)->nullable()->unique();
            $table->string('permit_number', 50)->nullable();
            $table->date('permit_expires_on')->nullable();
            $table->string('logo_path')->nullable();
            $table->boolean('uses_enj_logo')->default(false);
            $table->jsonb('documents')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schools');
    }
};
