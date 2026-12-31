<?php

namespace App\Http\Controllers\Duties;

use App\Enums\DutyFrequency;
use App\Http\Controllers\Controller;
use App\Support\Duties\DutyBoard;
use App\Support\Duties\DutyFacts;
use App\Support\Duties\DutyFilter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** القائمة والتقويم والسجل: للقراءة وحدها. */
class ListController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $filter = DutyFilter::from($request);
        $today = DutyBoard::today();
        $ready = DutyFacts::any();
        $dated = $ready && $filter->tab === 'dated' ? DutyBoard::dated($user, $filter, $today) : collect();

        return view('duties.index', [
            'user' => $user, 'filter' => $filter, 'today' => $today, 'ready' => $ready, 'dated' => $dated,
            'counts' => $ready && $filter->tab === 'dated' ? DutyBoard::counts($user, $filter, $today) : [],
            'rules' => $ready && $filter->tab !== 'dated' ? DutyBoard::rules($user, $filter, $filter->tab === 'events' ? DutyFrequency::Event : DutyFrequency::Ongoing) : collect(),
        ]);
    }

    public function calendar(Request $request): View
    {
        $today = DutyBoard::today();

        return view('duties.calendar', ['user' => $request->user(), 'today' => $today, 'months' => DutyFacts::any() ? DutyBoard::calendar($request->user(), $today) : null]);
    }

    public function archive(Request $request): View
    {
        return view('duties.archive', ['user' => $request->user(), 'entries' => DutyBoard::archive($request->user())]);
    }
}
