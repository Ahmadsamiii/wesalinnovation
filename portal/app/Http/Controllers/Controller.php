<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    /** لا يُعاد إلى عنوان خارج البوابة مهما قال المتصفح عن الصفحة السابقة. */
    protected function backInside(Request $request): RedirectResponse
    {
        $previous = url()->previous();
        $internal = parse_url($previous, PHP_URL_HOST) === $request->getHost();

        return redirect()->to($internal ? $previous : route('login'));
    }
}
