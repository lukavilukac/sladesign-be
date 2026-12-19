<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('shipping_price')->nullable();
        });

        // Existing orders keep the delivery they were made with: 500, free in Serbia from 5000.
        DB::table('orders')->update(['shipping_price' => 500]);
        DB::table('orders')->where('price', '>=', 5000)
            ->whereIn('shipping_id', DB::table('shippings')->select('id')->whereIn('country', ['Serbia', 'Srbija']))
            ->update(['shipping_price' => 0]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('shipping_price');
        });
    }
};
