<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class SessionController extends Controller
{
    /** نبضة النشاط: يجدّد وسيط المهلة آخر نشاط، فلا حاجة إلى شيء آخر هنا. */
    public function ping(): Response
    {
        return response()->noContent();
    }

    public function destroy(Request $request): RedirectResponse
    {
        Audit::record(AuditAction::LoggedOut, $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /** الواجهة رصدت الخمول كاملًا: تُنهى الجلسة ويُعرض السبب في شاشة الدخول. */
    public function expire(Request $request): RedirectResponse
    {
        Audit::record(AuditAction::SessionExpired, $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('notice', __('portal.session.expired'));
    }
}
