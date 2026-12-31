<?php

namespace App\Http\Controllers\Meetings;

use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Models\MeetingHours;
use App\Models\User;
use App\Support\Greeting;
use App\Support\Meetings\Availability;
use App\Support\Meetings\Booking;
use App\Support\Meetings\Guests;
use App\Support\Meetings\Hosts;
use App\Support\Meetings\MeetingTime;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** مواعيد مدير المشروع: ما حُجز منها، والأوقات التي يفتحها أو يغلقها. */
class MeetingController extends Controller
{
    public function index(Request $request): View
    {
        [$host, $hosts] = $this->host($request);
        $calendar = new Availability($host);
        $day = $request->input('day');
        $known = array_map(fn (CarbonImmutable $date): string => $date->toDateString(), $calendar->days());

        return view('meetings.index', [
            'user' => $request->user(), 'host' => $host, 'hosts' => $hosts, 'calendar' => $calendar,
            'day' => in_array($day, $known, true) ? $day : MeetingHours::USUAL,
            'meetings' => Meeting::upcoming()->where('manager_id', $host->id)->get(),
        ]);
    }

    /** «open» يفتح ساعات اليوم كلها و«close» يغلقها، و«reset» يعيده إلى الأوقات المعتادة. */
    public function hours(Request $request): RedirectResponse
    {
        [$host] = $this->host($request);
        $calendar = new Availability($host);
        $days = array_map(fn (CarbonImmutable $date): string => $date->toDateString(), $calendar->days());
        $data = $request->validate([
            'day' => ['required', 'string', Rule::in([MeetingHours::USUAL, ...$days])],
            'hours' => ['array'], 'hours.*' => ['integer', Rule::in(MeetingTime::starts())],
            'act' => ['required', Rule::in(['save', 'open', 'close', 'reset'])],
        ]);

        match ($data['act']) {
            'reset' => $calendar->reset($data['day']),
            'open' => $calendar->save($data['day'], MeetingTime::starts()),
            'close' => $calendar->save($data['day'], []),
            default => $calendar->save($data['day'], array_map(intval(...), $data['hours'] ?? [])),
        };

        return redirect()->to(route('meetings.index', ['manager' => $host->id, 'day' => $data['day']]).'#hours')->with('notice', __('meetings.saved'));
    }

    public function cancel(Request $request, Meeting $meeting): RedirectResponse
    {
        abort_unless(Hosts::managedBy($request->user())->contains('id', $meeting->manager_id), 403);
        Booking::cancel($meeting, $request->user());

        // من لم يعد مدير مشروع يخرج من القائمة مع آخر موعد له.
        $hosts = Hosts::managedBy($request->user());
        $page = match (true) {
            $hosts->contains('id', $meeting->manager_id) => route('meetings.index', ['manager' => $meeting->manager_id]),
            $hosts->isNotEmpty() => route('meetings.index'),
            default => route('home'),
        };

        return redirect()->to($page)->with('notice', __('meetings.cancelled'));
    }

    /** دعوة شخص إلى اجتماع الانطلاق: من المدير أو من يديره عنه. */
    public function invite(Request $request, Meeting $meeting): RedirectResponse
    {
        abort_unless(Hosts::managedBy($request->user())->contains('id', $meeting->manager_id) && $meeting->isKickoff(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', ...Guests::NAME],
            'email' => ['required', 'string', 'max:255', Guests::EMAIL],
        ]);

        $done = Booking::invite($meeting, Greeting::titled($request->user()), $data['name'], $data['email']);

        return redirect()->to(route('meetings.index', ['manager' => $meeting->manager_id]).'#meetings')->with($done === 'sent' ? 'notice' : 'error', __('meetings.invite.'.$done));
    }

    /**
     * @return array{User, Collection<int, User>}
     */
    private function host(Request $request): array
    {
        $hosts = Hosts::managedBy($request->user());
        abort_if($hosts->isEmpty(), 403);
        $host = $request->has('manager') ? $hosts->firstWhere('id', $request->integer('manager')) : $hosts->first();
        abort_if($host === null, 403);

        return [$host, $hosts];
    }
}
