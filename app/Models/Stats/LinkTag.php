<?php

namespace App\Models\Stats;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The name of one campaign, the same in the links for a Story, a post, a Reel and an ad (utm_campaign).
 * Its results are in shop_stats under that name, so they stay when the tag is deleted.
 */
class LinkTag extends Model
{
    protected $fillable = ['name'];

    /**
     * Short and readable in an address: "Novogodišnje mašne!" becomes "novogodisnje-masne".
     */
    public static function nameFrom(string $text): string
    {
        return Str::slug($text, '-', 'sr__lat');
    }
}
