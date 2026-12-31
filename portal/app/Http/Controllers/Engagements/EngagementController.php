<?php

namespace App\Http\Controllers\Engagements;

use App\Models\Engagement;
use App\Support\Engagements\EngagementAccess;
use App\Support\Engagements\EngagementFiles;
use App\Support\Engagements\EngagementFlow;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** ما يفعله مدير المشروع بعد إعداد العقد: إلغاؤه وإنهاؤه ومواعيده، وملفاه: العقد والإثبات النظامي. */
class EngagementController extends EngagementBaseController
{
    public function cancel(Request $request, Engagement $engagement): RedirectResponse
    {
        $user = $this->open($request, $engagement);
        $moved = EngagementFlow::cancel($engagement, $user, $this->seen($request), $this->reason($request));

        return $this->back($moved, 'cancelled');
    }

    public function end(Request $request, Engagement $engagement): RedirectResponse
    {
        $user = $this->open($request, $engagement);

        return $this->back(EngagementFlow::end($engagement, $user, $this->reason($request)), 'ended');
    }

    public function launch(Request $request, Engagement $engagement): RedirectResponse
    {
        $user = $this->open($request, $engagement);

        return $this->back(EngagementFlow::launch($engagement, $user, $this->day($request, 'launched_on')), 'launched');
    }

    public function extend(Request $request, Engagement $engagement): RedirectResponse
    {
        $user = $this->open($request, $engagement);
        $day = $this->day($request, 'ends_on');

        return $this->back(EngagementFlow::extend($engagement, $user, $day, $this->reason($request)), 'extended');
    }

    /** ملف العقد كما هو لهذا المستخدم الآن: مسودة أو نسخة موقّعة. */
    public function pdf(Request $request, Engagement $engagement): StreamedResponse
    {
        $file = app(EngagementFiles::class)->for($engagement, $this->open($request, $engagement));
        abort_if($file === null, 404);

        return response()->streamDownload(function () use ($file): void {
            echo $file['pdf'];
        }, $file['name'], ['Content-Type' => 'application/pdf']);
    }

    /** إثبات مقدم الخدمة لمن يعمل للشركة في هذا العقد وحده. */
    public function proof(Request $request, Engagement $engagement): StreamedResponse
    {
        $user = $this->open($request, $engagement);
        abort_unless(EngagementAccess::isInternal(EngagementAccess::capacities($user, $engagement)), 404);
        $proof = app(EngagementFiles::class)->proof($engagement);
        abort_if($proof === null, 404);

        return Storage::disk('local')->download($proof['path'], $proof['name'], ['Content-Type' => $proof['type']]);
    }

    private function reason(Request $request): string
    {
        return trim($request->validate(
            ['reason' => ['required', 'string', 'max:2000']],
            ['reason.required' => __('engagements.server.refused.note')],
        )['reason']);
    }

    private function day(Request $request, string $field): CarbonImmutable
    {
        return CarbonImmutable::parse($request->validate(
            [$field => ['required', 'date_format:Y-m-d', 'after:2020-01-01', 'before:2100-01-01']],
            [$field.'.*' => __('engagements.server.invalid.date')],
        )[$field]);
    }

    private function back(Engagement $engagement, string $notice): RedirectResponse
    {
        return redirect()->route('engagements.show', $engagement->id)->with('notice', __('engagements.ui.notice.'.$notice));
    }
}
