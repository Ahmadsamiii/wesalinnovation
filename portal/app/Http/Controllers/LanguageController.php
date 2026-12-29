<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LanguageController extends Controller
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, SetLocale::LOCALES, true), 404);

        SetLocale::remember($locale);
        $request->user()?->forceFill(['locale' => $locale])->save();

        // لا يُعاد إلى عنوان خارج البوابة مهما قال المتصفح عن الصفحة السابقة.
        $previous = url()->previous();
        $internal = parse_url($previous, PHP_URL_HOST) === $request->getHost();

        return redirect()->to($internal ? $previous : route('login'));
    }
}
