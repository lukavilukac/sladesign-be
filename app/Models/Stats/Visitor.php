<?php

namespace App\Models\Stats;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A browser whose owner agreed that the shop follows the visits. Who it is, is known only through an order.
 */
class Visitor extends Model
{
    const UPDATED_AT = null;

    protected $fillable = ['uuid'];

    protected $hidden = ['uuid'];

    public function events(): HasMany
    {
        return $this->hasMany(VisitorEvent::class);
    }

    /**
     * Enough to tell visitors apart. The whole ID stays out of the admin, because it is the key to the history.
     */
    public function label(): string
    {
        return '#'.strtoupper(substr($this->uuid, 0, 6));
    }
}
