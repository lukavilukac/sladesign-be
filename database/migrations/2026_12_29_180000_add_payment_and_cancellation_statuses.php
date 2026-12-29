<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('order_statuses')->upsert([
            ['id' => 4, 'title' => 'Paid'], // Was Done
            ['id' => 6, 'title' => 'Cancellation requested'],
            ['id' => 7, 'title' => 'Canceled'],
        ], ['id'], ['title']);

        Schema::table('orders', function (Blueprint $table) {
            $table->string('cancellation_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('cancellation_reason');
        });

        DB::table('orders')->whereIn('order_status_id', [6, 7])->update(['order_status_id' => 5]); // Failed
        DB::table('order_statuses')->whereIn('id', [6, 7])->delete();
        DB::table('order_statuses')->where('id', 4)->update(['title' => 'Done']);
    }
};
