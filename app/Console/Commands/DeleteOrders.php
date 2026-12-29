<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class DeleteOrders extends Command
{
    protected $signature = 'orders:delete-all
        {--dry-run : Only show what would be deleted (this is the default)}
        {--execute : Really delete, permanently}';

    protected $description = 'Permanently delete all orders and everything recorded about them, but not the customers';

    public function handle(): int
    {
        if ($this->option('execute') && $this->option('dry-run')) {
            $this->error('Use either --execute or --dry-run, not both. Nothing was deleted.');

            return self::FAILURE;
        }

        $this->line('Environment: '.app()->environment().', database: '.DB::connection()->getDatabaseName());

        if (! $this->option('execute')) {
            $this->show(array_map(fn (Builder $query) => $query->count(), $this->queries()), 'To delete');
            $this->info('Dry run: nothing was deleted. Add --execute to delete permanently.');

            return self::SUCCESS;
        }

        // All or nothing: after an error every row is still there.
        $deleted = DB::transaction(fn () => array_map(fn (Builder $query) => $query->delete(), $this->queries()));
        $this->show($deleted, 'Deleted');
        $this->info('All orders were permanently deleted.');

        return self::SUCCESS;
    }

    /**
     * In the order of deleting: what refers to another table goes before that table.
     * Without the models, because their observer would write the deleting into the order history.
     *
     * @return array<string, Builder>
     */
    private function queries(): array
    {
        return [
            'modifier_order_line' => DB::table('modifier_order_line'),
            'order_lines' => DB::table('order_lines'),
            'visitor_events (only orders)' => DB::table('visitor_events')->whereNotNull('order_id'),
            'orders' => DB::table('orders'),
            'shippings' => DB::table('shippings'),
            'order_attempts' => DB::table('order_attempts'),
            'activity_log (only order history)' => DB::table('activity_log')->where('log_name', 'orders'),
        ];
    }

    private function show(array $counts, string $title): void
    {
        $this->table(['Table', $title], array_map(null, array_keys($counts), array_values($counts)));
    }
}
