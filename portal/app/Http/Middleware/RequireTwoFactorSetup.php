<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** لا يُفتح شيء في البوابة قبل إعداد طريقتي التحقق. */
class RequireTwoFactorSetup
{
    public function handle(Request $request, Closure $next): Response
    {
        return $request->user()?->needsSetup()
            ? redirect()->route('setup.methods')
            : $next($request);
    }
}
