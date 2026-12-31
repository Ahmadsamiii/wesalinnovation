<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** من يكتب رمز التحقق بيده أو يلصق رابطه يصل إلى صفحة الوثيقة نفسها. */
class VerifyLookupController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $query = $request->query('code');
        $raw = is_string($query) ? trim($query) : '';
        $lang = in_array($request->query('l'), ['ar', 'en'], true) ? $request->query('l') : null;
        $lang !== null && app()->setLocale($lang);

        if ($raw === '') {
            return response()->view('verify.lookup');
        }

        $text = preg_match('~/verify/([A-Za-z0-9-]+)~', $raw, $found) === 1 ? $found[1] : $raw;
        $clean = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $text));
        // أوراق مسودات صدرت برقم يبدأ بـ WI-D قبل أن يصير الرمز وحده تحت الباركود.
        strlen($clean) === 13 && str_starts_with($clean, 'WID') && $clean = substr($clean, 3);

        if (strlen($clean) < 8 || strlen($clean) > 16) {
            return response()->view('verify.missing', ['code' => mb_substr($raw, 0, 24)], 404);
        }

        $draft = preg_match('~[?&]d=1(?:$|&)~', $raw) === 1 ? 1 : null;

        return redirect()->route('verify', array_filter(['code' => $clean, 'l' => $lang, 'd' => $draft]));
    }
}
