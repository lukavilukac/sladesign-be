<?php

namespace App\Http\Controllers\Api;

use App\Models\Stats\LinkTag;
use App\Models\Stats\ShopStats;
use Illuminate\Http\Request;

class StatsController
{
    /**
     * The shop does not wait for the answer and does not read it, so it is always empty.
     */
    public function count(Request $request, ShopStats $stats)
    {
        $host = parse_url((string) $request->header('Origin'), PHP_URL_HOST);
        // Sent as plain text: JSON would make the browser ask for permission first, in one more request.
        $data = json_decode($request->getContent(), true);

        if (in_array($host, config('shop.hosts'), true) && is_array($data)) {
            $stats->count($data, (string) $request->userAgent());
        }

        return response()->noContent();
    }

    /**
     * Only a visitor whose link has a tag from the admin is asked whether the shop may remember the link.
     */
    public function tag(string $name)
    {
        return response()->json(['valid' => LinkTag::where('name', $name)->exists()]);
    }
}
