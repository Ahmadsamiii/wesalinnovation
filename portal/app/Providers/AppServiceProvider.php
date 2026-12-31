<?php

namespace App\Providers;

use App\Http\Controllers\Meetings\MeetController;
use App\Support\Templates\MessageTranslator;
use App\Support\Templates\Overrides;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Overrides::class);
        $this->app->extend('translator', fn (Translator $translator): MessageTranslator => MessageTranslator::over($translator));
    }

    public function boot(): void
    {
        // الروابط المرسلة بالبريد تُبنى من APP_URL، لا من ترويسة Host التي يكتبها الطالب.
        $url = (string) config('app.url');
        URL::forceRootUrl($url);

        if (str_starts_with($url, 'https://')) {
            URL::forceScheme('https');
        }

        RateLimiter::for('intake', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));

        // كل حجز يرسل رسالتين، ومع المدعوين أكثر، فلا يُغرق أحد بريد غيره من رابط واحد. وما لا توقيع له لا يستهلك رصيد الجهة.
        RateLimiter::for('meet', fn (Request $request): Limit => Limit::perMinutes(10, ($request->has('invite') || array_filter(Arr::flatten((array) $request->input('guests'))) !== []) ? 4 : 10)
            ->by('meet|'.($request->hasValidSignatureWhileIgnoring(MeetController::CHOICES) ? $request->route('offer') : $request->ip())));

        // لكل مسار حده، فلا يستهلك مكتب كامل خلف عنوان واحد رصيدًا مشتركًا.
        RateLimiter::for('forms', fn (Request $request): Limit => Limit::perMinute(60)
            ->by(($request->user()?->id ?? $request->ip()).'|'.$request->route()?->getName()));
    }
}
