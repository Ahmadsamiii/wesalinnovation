<?php

namespace App\Http\Controllers\Engagements;

use App\Http\Controllers\Controller;
use App\Models\Engagement;
use App\Models\User;
use App\Support\Engagements\EngagementAccess;
use App\Support\Engagements\EngagementScreen;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class EngagementBaseController extends Controller
{
    /** من لا صفة له في العقد يُجاب 404 فلا يعرف بوجوده، ومن له صفة ولا يملك الفعل تُجيبه خطوات العقد 403. */
    protected function open(Request $request, Engagement $engagement): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_if(EngagementAccess::capacities($user, $engagement) === [], 404);

        return $user;
    }

    /**
     * الخطوة والنسخة اللتان رآهما المستخدم على الشاشة. حقل نسخة فارغ يعني أن العقد لم يُرسل بعد
     * حين فُتحت الصفحة، فيُقرأ صفرًا. وما لا حقل له في الصفحة لا يُفحص.
     *
     * @return array{step: ?string, version: ?int}
     */
    protected function seen(Request $request): array
    {
        $step = $request->input('step');

        return ['step' => is_string($step) ? $step : null, 'version' => $request->has('version') ? (int) $request->input('version') : null];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function page(string $view, Engagement $engagement, User $user, array $data = []): View
    {
        return view('engagements.'.$view, $data + EngagementScreen::frame($engagement, $user));
    }

    protected function toEngagement(Engagement $engagement, string $notice): RedirectResponse
    {
        return redirect()->route('engagements.show', $engagement->id)->with('notice', EngagementScreen::fit('notice.'.$notice, $engagement));
    }
}
