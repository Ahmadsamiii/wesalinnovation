<?php

namespace App\Http\Controllers\Engagements;

use App\Mail\EngagementCodeMail;
use App\Models\Engagement;
use App\Models\User;
use App\Support\AttemptResult;
use App\Support\CodeAttempt;
use App\Support\CodeInput;
use App\Support\Contracts\SignatureInk;
use App\Support\EmailCode;
use App\Support\Engagements\EngagementAccess;
use App\Support\Engagements\EngagementFacts;
use App\Support\Engagements\EngagementFlow;
use App\Support\Engagements\EngagementMoved;
use App\Support\Engagements\EngagementScreen;
use App\Support\Engagements\EngagementSigning;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** توقيع عقد الخدمات: رسم التوقيع أو صورته مع الموافقة، ثم رمز البريد، كتوقيع عقد المشروع. */
class SignController extends EngagementBaseController
{
    public function show(Request $request, Engagement $engagement): View|RedirectResponse
    {
        $user = $this->open($request, $engagement);

        if (! EngagementAccess::canAct($user, $engagement, 'sign')) {
            return redirect()->route('engagements.show', $engagement)->with(array_filter(['notice' => session('notice'), 'error' => session('error')]));
        }

        return $this->page('sign', $engagement, $user, [
            'party' => EngagementSigning::party($engagement), 'signer' => EngagementScreen::signer($engagement), 'summary' => EngagementFacts::summary($engagement),
            'other' => EngagementScreen::company($engagement),
        ]);
    }

    public function store(Request $request, Engagement $engagement): RedirectResponse
    {
        $user = $this->signer($request, $engagement);
        $data = $request->validate(['version' => ['required', 'integer']] + SignatureInk::rules(), SignatureInk::messages());

        if ((int) $data['version'] !== $engagement->current_version_id) {
            throw new EngagementMoved;
        }

        // قبل إرسال الرمز، فلا يُدخل رمز لتوقيع لن يُقبل.
        EngagementSigning::mustBeInTime($engagement);
        EngagementSigning::hold($engagement, $engagement->current_version_id, SignatureInk::read($data));

        return $this->send($engagement, $user, null);
    }

    public function code(Request $request, Engagement $engagement): View|RedirectResponse
    {
        $user = $this->open($request, $engagement);
        $held = EngagementSigning::held($engagement);

        return $held === null || ! EngagementAccess::canAct($user, $engagement, 'sign')
            ? redirect()->route('engagements.sign', $engagement)
            : $this->page('code', $engagement, $user, [
                'inbox' => $user->maskedInbox(), 'strokes' => $held['strokes'], 'signer' => EngagementScreen::signer($engagement),
            ]);
    }

    public function confirm(Request $request, Engagement $engagement): RedirectResponse
    {
        $user = $this->signer($request, $engagement);

        if (($held = $this->held($engagement)) === null) {
            return redirect()->route('engagements.sign', $engagement);
        }

        $code = CodeInput::read($request, 6);
        $result = CodeAttempt::run($user, 'mail', fn (): bool => EmailCode::check($user, $code, EngagementSigning::purpose($engagement)));

        if ($result !== AttemptResult::Passed) {
            return back()->withErrors(['code' => __('contracts.server.code.'.($result === AttemptResult::Wrong ? 'wrong' : 'locked'))]);
        }

        $moved = EngagementSigning::sign($engagement, $user, $held, $request);
        EngagementSigning::forget();

        return $this->toEngagement($moved, $moved->isDone() ? 'complete' : 'signed');
    }

    public function resend(Request $request, Engagement $engagement): RedirectResponse
    {
        $user = $this->signer($request, $engagement);

        return $this->held($engagement) === null
            ? redirect()->route('engagements.sign', $engagement)
            : $this->send($engagement, $user, __('portal.two_factor.resent'));
    }

    /**
     * الرسم المحفوظ لهذه النسخة. ورسم نسخة تغيّرت بعده لا يُوقَّع به: يُقرأ العقد من جديد أولًا.
     *
     * @return array{engagement: int, step: string, version: int, strokes: array<string, mixed>}|null
     */
    private function held(Engagement $engagement): ?array
    {
        if (EngagementSigning::outdated($engagement)) {
            EngagementSigning::forget();

            throw new EngagementMoved;
        }

        return EngagementSigning::held($engagement);
    }

    /** العقد في خطوة توقيع، وهذا المستخدم صاحبها. */
    private function signer(Request $request, Engagement $engagement): User
    {
        $user = $this->open($request, $engagement);
        $seen = $this->seen($request)['step'];

        if (EngagementSigning::party($engagement) === null || ($seen !== null && $seen !== $engagement->step)) {
            throw new EngagementMoved;
        }

        EngagementFlow::mustAct($user, $engagement, 'sign');

        return $user;
    }

    private function send(Engagement $engagement, User $user, ?string $notice): RedirectResponse
    {
        $purpose = EngagementSigning::purpose($engagement);
        $reason = EmailCode::send($user, $purpose, fn (string $code): EngagementCodeMail => new EngagementCodeMail($code, $engagement));

        // لا رمز صالح في الطريق: يبقى في صفحة التوقيع ومعه السبب.
        if ($reason !== null && ! EmailCode::hasActive($user, $purpose)) {
            return redirect()->route('engagements.sign', $engagement)->with('error', __('portal.two_factor.'.$reason));
        }

        $text = $reason === null ? $notice : __('portal.two_factor.'.$reason);

        return redirect()->route('engagements.code', $engagement)->with(array_filter(['notice' => $text]));
    }
}
