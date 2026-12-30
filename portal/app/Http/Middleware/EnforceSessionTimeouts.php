<?php

namespace App\Http\Middleware;

use App\Enums\AuditAction;
use App\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * الخادم هو من ينهي الجلسة مهما فعل المتصفح: خمول، أو مرور المدة الكاملة، أو
 * إيقاف الحساب. تنبيه الواجهة قبل الخروج يسبقه ولا يغني عنه.
 */
class EnforceSessionTimeouts
{
    /** هامش لأن نبضة النشاط تصل مرة في الدقيقة على الأكثر. */
    private const GRACE_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $now = now()->getTimestamp();
        $seenAt = (int) $request->session()->get('auth.seen_at', 0);
        $startedAt = (int) $request->session()->get('auth.started_at', 0);
        $expired = $now - $seenAt > config('portal.idle_minutes') * 60 + self::GRACE_SECONDS
            || $now - $startedAt > config('portal.absolute_minutes') * 60;

        if ($expired || ! $user->isActive()) {
            Audit::record(AuditAction::SessionExpired, $user);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['expired' => true], 401)
                : redirect()->route('login')->with('notice', __('portal.session.expired'));
        }

        // الجرس يُحدَّث وحده في الصفحة المفتوحة، وليس ذلك نشاطًا من صاحبها.
        if (! $request->routeIs('notices.bell')) {
            $request->session()->put('auth.seen_at', $now);
        }

        return $next($request);
    }
}
