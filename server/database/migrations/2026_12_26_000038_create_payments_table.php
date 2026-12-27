<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('term_enrollment_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->nullable()->index()->constrained('students', 'user_id')->restrictOnDelete();
            $table->string('description');
            $table->decimal('amount', 10, 2);
            $table->enum('method', ['cash', 'e_wallet', 'bank_transfer', 'check']);
            $table->string('reference', 100)->nullable();
            $table->string('receipt_number', 50);
            $table->date('paid_on');
            $table->foreignId('received_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->foreignId('voided_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'receipt_number']);
        });

        DB::statement('alter table payments add constraint payments_for_check check (num_nonnulls(term_enrollment_id, student_id) = 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
