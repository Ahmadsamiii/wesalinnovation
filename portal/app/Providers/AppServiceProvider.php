<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // الروابط المرسلة بالبريد تُبنى من APP_URL، لا من ترويسة Host التي يكتبها الطالب.
        $url = (string) config('app.url');
        URL::forceRootUrl($url);

        if (str_starts_with($url, 'https://')) {
            URL::forceScheme('https');
        }

        RateLimiter::for('intake', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));

        // لكل مسار حده، فلا يستهلك مكتب كامل خلف عنوان واحد رصيدًا مشتركًا.
        RateLimiter::for('forms', fn (Request $request): Limit => Limit::perMinute(60)
            ->by(($request->user()?->id ?? $request->ip()).'|'.$request->route()?->getName()));
    }
}
