<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daily totals only. There is no row for a visitor, no address and no identifier.
     */
    public function up(): void
    {
        Schema::create('shop_stats', function (Blueprint $table) {
            $table->id();
            $table->date('day'); // In Serbia
            $table->string('event', 20);
            // Empty instead of null, because a unique index does not compare nulls.
            $table->string('source', 30)->default('');
            $table->string('campaign', 100)->default('');
            $table->string('ad', 100)->default('');
            $table->string('detail', 60)->default('');
            $table->string('device', 10)->default('');
            $table->unsignedBigInteger('product_id')->default(0);
            $table->unsignedInteger('total');
            $table->unique(['day', 'event', 'source', 'campaign', 'ad', 'detail', 'device', 'product_id'], 'shop_stats_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_stats');
    }
};
