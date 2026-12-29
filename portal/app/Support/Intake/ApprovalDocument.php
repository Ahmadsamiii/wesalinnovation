<?php

namespace App\Support\Intake;

use Illuminate\Support\Facades\Http;
use Throwable;

/** ملف وثيقة الاعتماد كما تصدره صفحة العرض، ليرفق ببريد المالك. */
class ApprovalDocument
{
    private const MAX_BYTES = 5_000_000;

    private const TIMEOUT_SECONDS = 8;

    /** null إن تعذر جلبه، فيخرج البريد برابط الوثيقة وحده. */
    public static function pdf(string $url): ?string
    {
        try {
            // بلا إعادة توجيه: العنوان المفحوص عند الاستقبال هو وحده ما يُطلب.
            $response = Http::timeout(self::TIMEOUT_SECONDS)->withOptions(['allow_redirects' => false])->get($url);
        } catch (Throwable $error) {
            report($error);

            return null;
        }

        $body = $response->successful() ? $response->body() : '';

        return str_starts_with($body, '%PDF-') && strlen($body) <= self::MAX_BYTES ? $body : null;
    }
}
