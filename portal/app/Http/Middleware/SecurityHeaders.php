<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    private const POLICY = "default-src 'self'; img-src 'self' data:; object-src 'none'; "
        ."base-uri 'self'; form-action 'self'; frame-ancestors 'none'";

    /**
     * معاينة قالب البريد في إطار من البوابة نفسها: نص وصور وخطوط، بلا سكربت ولا نموذج ولا اتصال.
     * أنماط البريد داخل صفحته، ففي هذا الرد وحده يُسمح بها. وallow-same-origin لتقيس الصفحة ارتفاعه.
     */
    private const PREVIEW = "default-src 'none'; img-src 'self' data:; font-src 'self'; style-src 'unsafe-inline'; "
        ."base-uri 'none'; form-action 'none'; frame-ancestors 'self'; sandbox allow-same-origin";

    /**
     * ملف العقد يُعرض في إطار من صفحة العقد نفسها. عارض الملفات في المتصفح لا يعمل إن مُنع الكائن،
     * فيُرفع المنع في هذا الرد وحده، وبقية القيود كما هي.
     */
    private const FILE = "default-src 'self'; img-src 'self' data:; base-uri 'none'; form-action 'none'; frame-ancestors 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;
        $isPreview = $request->routeIs('templates.preview') && $response->isSuccessful();
        $isFile = $request->routeIs('contract.file') && $response->isSuccessful();

        $headers->set('Content-Security-Policy', $isPreview ? self::PREVIEW : ($isFile ? self::FILE : self::POLICY));
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', $isPreview || $isFile ? 'SAMEORIGIN' : 'DENY');
        // روابط التفعيل والاستعادة تحمل رمزًا في العنوان، فلا يُرسل مصدر الصفحة لأحد.
        $headers->set('Referrer-Policy', 'no-referrer');
        $headers->set('Permissions-Policy', 'camera=(), geolocation=(), microphone=(), payment=()');
        // لا تُحفظ صفحات الحساب والرموز في ذاكرة المتصفح.
        $headers->set('Cache-Control', 'no-store, private');

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
