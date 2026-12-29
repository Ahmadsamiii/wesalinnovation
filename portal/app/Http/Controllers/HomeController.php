<?php

namespace App\Http\Controllers;

use App\Support\Access;
use App\Support\ProjectAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** صفحة البوابة: كل نظام للمستخدم فيه دور، ودوره الأوسع. */
class HomeController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $projects = ProjectAccess::visibleTo($user)->orderByDesc('id')->get();

        // صاحب المشروع الواحد من العملاء يصل إليه مباشرة.
        if ($user->isClient() && $projects->count() === 1) {
            return redirect()->route('projects.show', $projects->first());
        }

        return view('home', [
            'projects' => $projects,
            'user' => $user,
            'systems' => array_map(fn (array $roles): string => $roles[0], Access::rolesFor($user)),
            'now' => now('Asia/Riyadh'),
        ]);
    }
}
