<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The value of the orders that a link brought in a day, without delivery.
     */
    public function up(): void
    {
        Schema::table('shop_stats', function (Blueprint $table) {
            $table->decimal('amount', 12, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('shop_stats', function (Blueprint $table) {
            $table->dropColumn('amount');
        });
    }
};
