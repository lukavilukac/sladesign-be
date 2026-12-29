<?php

namespace App\Models\Stats;

use App\Models\Order\Order;
use App\Models\Product\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitorEvent extends Model
{
    const UPDATED_AT = null;

    protected $fillable = ['event', 'source', 'campaign', 'ad', 'detail', 'product_id', 'order_id'];

    public function visitor(): BelongsTo
    {
        return $this->belongsTo(Visitor::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function place(): string
    {
        return VisitSource::LABELS[$this->source] ?? $this->source;
    }
}
