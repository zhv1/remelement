<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('bazon_export_status')->default('not_requested')->index();
            $table->unsignedBigInteger('bazon_sale_id')->nullable()->unique();
            $table->timestamp('bazon_exported_at')->nullable();
            $table->unsignedInteger('bazon_export_attempts')->default(0);
            $table->text('bazon_export_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['bazon_export_status']);
            $table->dropUnique(['bazon_sale_id']);
            $table->dropColumn([
                'bazon_export_status',
                'bazon_sale_id',
                'bazon_exported_at',
                'bazon_export_attempts',
                'bazon_export_error',
            ]);
        });
    }
};
