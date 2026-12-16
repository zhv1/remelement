<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Флаг фактического удержания склада по сделке.
     *
     * Позволяет отличить «Оплачено» после резерва от «Оплачено»
     * без резерва и не трогать чужой резерв при выдаче/отмене.
     */
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->timestamp('stock_reserved_at')->nullable()->after('reserve_until');
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn('stock_reserved_at');
        });
    }
};
