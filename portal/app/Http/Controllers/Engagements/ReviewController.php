<?php

namespace App\Http\Controllers\Engagements;

use App\Models\Engagement;
use App\Support\Engagements\EngagementFlow;
use App\Support\Engagements\EngagementScreen;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** صفحة العقد لكل من له صفة فيه، وقرار من يراجعه: اعتماده، أو إعادته بملاحظة. */
class ReviewController extends EngagementBaseController
{
    public function show(Request $request, Engagement $engagement): View
    {
        $user = $this->open($request, $engagement);

        return $this->page('show', $engagement, $user, EngagementScreen::show($engagement, $user));
    }

    public function approve(Request $request, Engagement $engagement): RedirectResponse
    {
        $user = $this->open($request, $engagement);
        $request->validate(['step' => ['required', 'string'], 'version' => ['required', 'integer']]);

        return $this->toEngagement(EngagementFlow::approve($engagement, $user, $this->seen($request)), 'approved');
    }

    public function giveBack(Request $request, Engagement $engagement): RedirectResponse
    {
        $user = $this->open($request, $engagement);
        $data = $request->validate(
            ['step' => ['required', 'string'], 'version' => ['required', 'integer'], 'note' => ['required', 'string', 'max:2000']],
            ['note.required' => __('engagements.server.refused.note')],
        );
        $moved = EngagementFlow::return($engagement, $user, $this->seen($request), trim($data['note']));

        return $this->toEngagement($moved, $user->isProvider() ? 'asked' : 'returned');
    }
}
