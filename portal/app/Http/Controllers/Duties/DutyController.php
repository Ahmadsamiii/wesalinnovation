<?php

namespace App\Http\Controllers\Duties;

use App\Http\Controllers\Controller;
use App\Models\DutyOccurrence;
use App\Models\DutyProof;
use App\Models\DutyRule;
use App\Support\Duties\DutyAccess;
use App\Support\Duties\DutyBoard;
use App\Support\Duties\DutyProofs;
use App\Support\Duties\DutyWork;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** موعد واحد: قراءته، وخطواته، وإثباته، وإنجازه. ولا يفتحه إلا مسؤوله أو المدير التنفيذي أو مدير النظام. */
class DutyController extends Controller
{
    public function show(Request $request, int $occurrence): View
    {
        $item = $this->find($request, $occurrence);

        return view('duties.show', [
            'user' => $request->user(), 'duty' => $item->load(['rule.reviewer', 'proofs', 'doneBy']), 'today' => DutyBoard::today(),
        ]);
    }

    public function save(Request $request, int $occurrence): RedirectResponse
    {
        $item = $this->open($request, $occurrence);
        $data = $request->validate(['steps' => ['array', 'max:30'], 'steps.*' => ['integer', 'min:0', 'max:60'], 'note' => ['nullable', 'string', 'max:2000']]);
        DutyWork::save($item, array_map(intval(...), $data['steps'] ?? []), $data['note'] ?? null);

        return $this->back($item, 'saved');
    }

    public function proof(Request $request, int $occurrence): RedirectResponse
    {
        $item = $this->open($request, $occurrence);

        if (DutyProofs::full($item)) {
            return $this->back($item, null, __('duties.show.proof_full', ['max' => config('duties.max_proofs')]));
        }

        $request->validate(['file' => DutyProofs::rules()], ['file.*' => __('duties.show.proof_bad')]);
        DutyProofs::store($item, $request->file('file'), $request->user());

        return $this->back($item, 'proof_saved');
    }

    public function done(Request $request, int $occurrence): RedirectResponse
    {
        $item = $this->open($request, $occurrence);

        return DutyWork::complete($item, $request->user()) ? $this->back($item, 'finished') : $this->back($item, null, __('duties.show.finish_need'));
    }

    public function reopen(Request $request, int $occurrence): RedirectResponse
    {
        $item = $this->find($request, $occurrence);
        DutyWork::reopen($item, $request->user());

        return $this->back($item, 'reopened');
    }

    public function download(Request $request, int $occurrence, int $proof): StreamedResponse
    {
        $item = $this->find($request, $occurrence);
        $file = DutyProof::query()->where('duty_occurrence_id', $item->id)->findOrFail($proof);
        abort_unless(Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->download($file->path, $file->original_name);
    }

    public function event(Request $request, DutyRule $rule): RedirectResponse
    {
        abort_unless($rule->active && DutyAccess::canWork($request->user(), $rule) && $rule->frequency->value === 'event', 404);
        $data = $request->validate(['day' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']], ['day.*' => __('duties.events.bad_date')]);
        $item = DutyWork::record($rule, CarbonImmutable::parse($data['day'], 'Asia/Riyadh'), $request->user());

        return redirect()->route('duties.show', $item->id)->with('notice', __('duties.events.saved'));
    }

    public function check(Request $request, DutyRule $rule): RedirectResponse
    {
        abort_unless($rule->active && DutyAccess::canWork($request->user(), $rule) && $rule->frequency->value === 'ongoing', 404);
        DutyWork::check($rule, $request->user());

        return redirect()->route('duties.index', ['tab' => 'standing'])->with('notice', __('duties.standing.saved'));
    }

    /** الموعد إن كان للقارئ فيه دور، وإلا 404. */
    private function find(Request $request, int $id): DutyOccurrence
    {
        $item = DutyOccurrence::with('rule')->findOrFail($id);
        abort_unless($item->rule->active && DutyAccess::canWork($request->user(), $item->rule), 404);

        return $item;
    }

    /** الموعد غير المنجز: ما أُنجز لا يتغير حتى يُعاد فتحه. */
    private function open(Request $request, int $id): DutyOccurrence
    {
        $item = $this->find($request, $id);
        abort_if($item->isDone(), 409);

        return $item;
    }

    private function back(DutyOccurrence $item, ?string $done, ?string $error = null): RedirectResponse
    {
        $back = redirect()->route('duties.show', $item->id);

        return $error === null ? $back->with('notice', __('duties.show.'.$done)) : $back->with('error', $error);
    }
}
