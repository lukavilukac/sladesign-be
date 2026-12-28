<?php

use App\Models\Order\Order;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Nullable, so that an order sent to the old code during a deployment is not lost.
            $table->string('order_number', 5)->nullable()->unique();
            $table->char('checkout_key', 64)->nullable()->unique();
        });

        foreach (DB::table('orders')->pluck('id') as $id) {
            DB::table('orders')->where('id', $id)->update(['order_number' => Order::newOrderNumber()]);
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['order_number']);
            $table->dropUnique(['checkout_key']);
            $table->dropColumn(['order_number', 'checkout_key']);
        });
    }
};
