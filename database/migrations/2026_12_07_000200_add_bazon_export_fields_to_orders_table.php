<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('bazon_document_id')->nullable()->unique()->after('status');
            $table->string('bazon_export_status', 30)->default('disabled')->index()->after('bazon_document_id');
            $table->unsignedInteger('bazon_export_attempts')->default(0)->after('bazon_export_status');
            $table->text('bazon_export_error')->nullable()->after('bazon_export_attempts');
            $table->timestamp('bazon_exported_at')->nullable()->after('bazon_export_error');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['bazon_document_id']);
            $table->dropColumn([
                'bazon_document_id',
                'bazon_export_status',
                'bazon_export_attempts',
                'bazon_export_error',
                'bazon_exported_at',
            ]);
        });
    }
};
