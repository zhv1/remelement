<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bazon_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('status', 20)->index();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('window_started_at')->nullable();
            $table->timestamp('window_ended_at')->nullable();
            $table->unsignedInteger('donors_total')->default(0);
            $table->unsignedInteger('products_total')->default(0);
            $table->unsignedInteger('archived_total')->default(0);
            $table->unsignedInteger('hidden_total')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bazon_sync_runs');
    }
};
