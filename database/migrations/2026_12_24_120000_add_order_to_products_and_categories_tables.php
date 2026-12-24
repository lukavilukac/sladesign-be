<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('order_trending')->nullable();
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->unsignedInteger('order')->nullable();
        });

        // The shop has shown the categories by id until now, so they keep that order.
        foreach (DB::table('categories')->orderBy('id')->pluck('id') as $index => $id) {
            DB::table('categories')->where('id', $id)->update(['order' => $index + 1]);
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('order_trending');
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('order');
        });
    }
};
