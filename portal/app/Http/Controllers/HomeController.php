<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        return view('home', [
            'user' => $user,
            'codesLeft' => $user->backupCodes()->whereNull('used_at')->count(),
        ]);
    }
}
