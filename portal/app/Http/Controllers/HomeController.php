<?php

namespace App\Http\Controllers;

use App\Support\Access;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** صفحة البوابة: كل نظام للمستخدم فيه دور، ودوره الأوسع. */
class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        return view('home', [
            'user' => $user,
            'systems' => array_map(fn (array $roles): string => $roles[0], Access::rolesFor($user)),
            'now' => now('Asia/Riyadh'),
        ]);
    }
}
