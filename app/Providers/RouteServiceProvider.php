<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/admin/orders';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            $visitor = $request->user()?->id ?: $request->ip();

            // The server of the webshop reads the catalog for all visitors from one address, so reading has its own, higher limit.
            return $request->isMethodSafe()
                ? Limit::perMinute(600)->by('read:'.$visitor)
                : Limit::perMinute(60)->by($visitor);
        });

        // Many phones share one address of a mobile operator.
        RateLimiter::for('stats', fn (Request $request) => Limit::perMinute(300)->by('stats:'.$request->ip()));

        // Every order sends two emails, so without a limit a stranger could flood the shop and any inbox.
        RateLimiter::for('orders', function (Request $request) {
            $email = $request->input('email_address');
            $limits = [
                Limit::perMinute(5)->by('minute:'.$request->ip()),
                Limit::perHour(20)->by('hour:'.$request->ip()),
            ];
            if (is_string($email)) {
                $limits[] = Limit::perHour(5)->by('email:'.mb_strtolower(trim($email)));
            }

            return $limits;
        });

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
