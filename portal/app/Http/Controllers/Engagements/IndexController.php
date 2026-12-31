<?php

namespace App\Http\Controllers\Engagements;

use App\Http\Controllers\Controller;
use App\Models\Engagement;
use App\Support\Contracts\Roster;
use App\Support\Engagements\EngagementAccess;
use App\Support\Engagements\EngagementCards;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** قائمة عقود الخدمات في كل المشاريع، للشؤون القانونية والمدير التنفيذي ومدير النظام. */
class IndexController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless(EngagementAccess::staff($user), 404);
        $roster = new Roster;
        $engagements = Engagement::with(EngagementAccess::PEOPLE)->orderByDesc('step_since')->orderByDesc('id')->get();

        return view('engagements.index', [
            'user' => $user,
            'cards' => $engagements->map(fn (Engagement $engagement): array => EngagementCards::of($engagement, $user, $roster))->all(),
        ]);
    }
}
