<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only visitors who agreed to it.
        Schema::create('visitors', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // The same is in the browser of the visitor
            $table->timestamp('created_at')->nullable()->index();
        });

        // The order is connected here and not in the orders table, whose changes are kept in the order history for good.
        Schema::create('visitor_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visitor_id')->constrained()->cascadeOnDelete();
            $table->string('event', 20);
            $table->string('source', 30)->default('');
            $table->string('campaign', 100)->default('')->index();
            $table->string('ad', 100)->default('');
            $table->string('detail', 60)->default('');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->foreignId('order_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        // What stays of the visitors whose history was deleted: only sums, because one row for each of them could be matched with an order.
        Schema::create('visitor_totals', function (Blueprint $table) {
            $table->id();
            $table->date('month');
            $table->string('source', 30);
            $table->string('campaign', 100);
            $table->unsignedInteger('visitors');
            $table->unsignedInteger('visits');
            $table->unsignedInteger('added');
            $table->unsignedInteger('ordered');
            $table->unsignedInteger('days_to_order');
            $table->unique(['month', 'source', 'campaign']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_totals');
        Schema::dropIfExists('visitor_events');
        Schema::dropIfExists('visitors');
    }
};
