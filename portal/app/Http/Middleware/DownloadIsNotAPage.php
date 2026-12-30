<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** تنزيل ملف ليس صفحة يُعاد إليها: لا يُحفظ عنوانه عنوانًا سابقًا، وإلا نزّل الحفظُ التالي الملف من جديد. */
class DownloadIsNotAPage
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // الإطار لا يحفظ عنوان الطلب المسبق، فيُعامل التنزيل مثله.
        if (str_starts_with((string) $response->headers->get('Content-Disposition'), 'attachment')) {
            $request->headers->set('Purpose', 'prefetch');
        }

        return $response;
    }
}
