<?php

use App\Http\Middleware\DownloadIsNotAPage;
use App\Http\Middleware\EnforceSessionTimeouts;
use App\Http\Middleware\RequireTwoFactorSetup;
use App\Http\Middleware\ScrubUserAgent;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Support\Theme;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // عامة لا ضمن web: تشمل 404 و405 و429 وصفحة الصيانة أيضًا.
        $middleware->prepend([ScrubUserAgent::class, SetLocale::class, SecurityHeaders::class]);
        $middleware->web(append: [EnforceSessionTimeouts::class, DownloadIsNotAPage::class]);
        // الرابط الموقّع هو الإذن، وتبقى صفحة الموعد صالحة مهما طال فتحها.
        $middleware->validateCsrfTokens(except: ['meet/*', 'kickoff/*']);
        $middleware->encryptCookies(except: [SetLocale::COOKIE, Theme::COOKIE]);
        $middleware->trustHosts(at: fn (): array => [
            '^'.preg_quote((string) parse_url((string) config('app.url'), PHP_URL_HOST)).'$',
        ], subdomains: false);
        $middleware->alias(['setup.done' => RequireTwoFactorSetup::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // صورة التوقيع لا تُعاد إلى الجلسة مع خطأ النموذج: محفوظة في التبويب.
        $exceptions->dontFlash('image');

        // صفحة بقيت مفتوحة حتى انتهت جلستها: تعود إلى الدخول برسالة بدل «419».
        $exceptions->render(function (HttpException $e) {
            if ($e->getPrevious() instanceof TokenMismatchException) {
                return redirect()->route('login')->with('notice', __('portal.session.expired'));
            }
        });
    })->create();
