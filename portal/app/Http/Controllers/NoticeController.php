<?php

namespace App\Http\Controllers;

use App\Support\Notices\Notices;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** مركز الإشعارات. لا يرى أحد إلا إشعاراته. */
class NoticeController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $unread = $request->query('show') === 'unread';

        return view('notices.index', [
            'user' => $user,
            'only' => $unread,
            'count' => Notices::unread($user),
            'latest' => Notices::of($user)->max('id'),
            'notices' => Notices::of($user)->when($unread, fn ($query) => $query->whereNull('read_at'))
                ->orderByDesc('id')->simplePaginate(20)->withQueryString(),
        ]);
    }

    /** الجرس وحده، تطلبه الصفحة المفتوحة لتظهر الإشعارات الجديدة. */
    public function bell(Request $request): View
    {
        // طلب الجرس لا يستهلك رسالة «تم» التي تنتظر الصفحة التالية.
        $request->session()->reflash();

        return view('notices._bell', ['user' => $request->user(), 'back' => $request->query('from')]);
    }

    /** الصفحة المقصودة هي التي تتحقق من حق الوصول إليها. */
    public function open(Request $request, int $notice): RedirectResponse
    {
        $notice = Notices::of($request->user())->findOrFail($notice);
        $notice->read_at ?? $notice->update(['read_at' => now()]);

        return redirect($notice->path);
    }

    public function read(Request $request, int $notice): RedirectResponse
    {
        Notices::of($request->user())->whereKey($notice)->whereNull('read_at')->update(['read_at' => now()]);

        return $this->back($request);
    }

    public function readAll(Request $request): RedirectResponse
    {
        Notices::of($request->user())->whereNull('read_at')->where('id', '<=', $request->integer('until'))->update(['read_at' => now()]);

        return $this->back($request);
    }

    /** الصفحة التي ضُغط فيها الزر يحملها النموذج: آخر صفحة في الجلسة قد تكون تحميل ملف أو من تبويب آخر. */
    private function back(Request $request): RedirectResponse
    {
        $page = $request->string('back')->value();

        return redirect(preg_match('#^/(?![/\\\\])#', $page) ? $page : route('notices.index'));
    }
}
