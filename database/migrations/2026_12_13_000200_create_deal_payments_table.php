<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deal_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method')->default('cash');
            $table->string('comment')->nullable();
            $table->timestamp('paid_at');
            $table->timestamps();

            $table->index(['deal_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_payments');
    }
};
