<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * اسم المتصفح يُكتب في سجل التدقيق وجدول الجلسات. بايتات ليست UTF-8 ترفضها قاعدة
 * البيانات فيفشل الطلب قبل أن تُحتسب المحاولة.
 */
class ScrubUserAgent
{
    public function handle(Request $request, Closure $next): Response
    {
        $agent = (string) $request->headers->get('User-Agent');
        $request->headers->set('User-Agent', mb_substr(mb_scrub($agent, 'UTF-8'), 0, 500));

        return $next($request);
    }
}
