<?php

namespace App\Http\Controllers\Api;

use App\Models\Stats\ShopStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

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
            try {
                $stats->count($data, (string) $request->userAgent());
            } catch (Throwable $exception) {
                // Only logged: an error email for every visitor would be worse than a missing number.
                Log::warning('A shop event was not counted', ['exception' => $exception->getMessage()]);
            }
        }

        return response()->noContent();
    }
}
