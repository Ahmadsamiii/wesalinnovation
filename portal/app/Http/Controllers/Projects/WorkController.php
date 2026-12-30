<?php

namespace App\Http\Controllers\Projects;

use App\Models\Contract;
use App\Models\Project;
use App\Models\ProjectNeed;
use App\Models\ProjectPayment;
use App\Models\ProjectTask;
use App\Support\Access;
use App\Support\Contracts\Flow;
use App\Support\Projects\Notify;
use App\Support\Projects\WorkingDays;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** عمل مدير المشروع: مراحل المشروع، وحالات المهام، والمطلوب من العميل، والسداد. */
class WorkController extends ProjectBaseController
{
    /** الحالة التالية لما ينقله المدير بيده. ما عداها تنقله نقاط الاعتماد. */
    private const NEXT = ['awaiting_contract' => 'contract_signed', 'delivered' => 'support', 'support' => 'closed'];

    public function advance(Request $request, Project $project): RedirectResponse
    {
        $this->role($request, $project, 'manager');
        // الحالة التي رآها المدير على الشاشة: ضغطتان لا تنقلان المشروع خطوتين.
        $from = $request->validate(['from' => ['required', 'string', 'in:'.implode(',', array_keys(self::NEXT))]])['from'];
        $next = self::NEXT[$from];
        $user = $request->user();
        // العقد يُوقّع في البوابة. تسجيل عقد وُقّع خارجها لمدير النظام وحده.
        abort_if($from === 'awaiting_contract' && ! Access::isAdmin($user), 403);

        $moved = DB::transaction(function () use ($project, $from, $next, $user): bool {
            if (Project::whereKey($project->id)->where('status', $from)->update(['status' => $next]) === 0) {
                return false;
            }

            if ($from === 'awaiting_contract') {
                Flow::manual(Contract::of($project), $user);
            }

            $project->events()->create(['user_id' => $user->id, 'type' => $next]);

            return true;
        });

        if (! $moved) {
            return redirect()->route('projects.show', $project)->with('error', __('projects.manage.stale'));
        }

        return $this->done('projects.show', $project);
    }

    /** تسجيل توقيع العقد بالخطأ يُتراجع عنه قبل تحديد موعد الانطلاق. */
    public function undoContract(Request $request, Project $project): RedirectResponse
    {
        $this->role($request, $project, 'manager');
        $user = $request->user();
        abort_unless(Access::isAdmin($user), 403);

        $undone = DB::transaction(function () use ($project, $user): bool {
            $moved = Project::whereKey($project->id)->where('status', 'contract_signed')->whereNull('kickoff_date')->update(['status' => 'awaiting_contract']);
            throw_if($moved === 1 && ! Flow::undoManual(Contract::of($project), $user), ConflictHttpException::class);

            return $moved === 1;
        });

        return $undone ? $this->done('projects.show', $project)
            : redirect()->route('projects.show', $project)->with('error', __('projects.manage.stale'));
    }

    public function kickoff(Request $request, Project $project): RedirectResponse
    {
        $this->role($request, $project, 'manager');
        abort_unless($project->status === 'contract_signed' || $project->status === 'in_progress', 409);
        $working = function (string $attribute, string $value, Closure $fail): void {
            if (WorkingDays::count(Carbon::parse($value), Carbon::parse($value)) === 0) {
                $fail(__('projects.manage.not_working_day'));
            }
        };
        $date = $request->validate(['date' => ['bail', 'required', 'date_format:Y-m-d', $working]])['date'];

        DB::transaction(function () use ($project, $date, $request): void {
            // تُقرأ الحالة من جديد: قد يُتراجع عن تسجيل العقد في اللحظة نفسها.
            $locked = Project::whereKey($project->id)->lockForUpdate()->sole();
            abort_unless(in_array($locked->status, ['contract_signed', 'in_progress'], true), 409);
            // بعد فتح أول نقطة اعتماد تُحسب المهل من الموعد، فلا يُغيَّر.
            abort_if($locked->gates()->whereNotNull('opened_at')->exists(), 409);
            $locked->update(['kickoff_date' => $date, 'status' => 'in_progress']);
            $locked->events()->create(['user_id' => $request->user()->id, 'type' => 'kickoff_set', 'meta' => ['date' => $date]]);
        });

        return $this->done('projects.show', $project);
    }

    public function task(Request $request, Project $project, ProjectTask $task): RedirectResponse
    {
        $this->role($request, $project, 'manager');
        abort_unless($task->project_id === $project->id, 404);
        $status = $request->validate(['status' => ['required', 'in:todo,doing,done']])['status'];

        if ($status !== 'todo' && ($reason = $this->locked($project, $task)) !== null) {
            return redirect()->route('projects.roadmap', $project)->with('error', __('projects.roadmap.'.$reason));
        }

        $task->update(['status' => $status]);

        return $this->done('projects.roadmap', $project);
    }

    public function need(Request $request, Project $project, ProjectNeed $need): RedirectResponse
    {
        $this->role($request, $project, 'manager', 'owner');
        abort_unless($need->project_id === $project->id, 404);

        if ($need->done_at === null) {
            $need->update(['done_at' => now()]);
            $project->events()->create(['user_id' => $request->user()->id, 'type' => 'need_done', 'meta' => ['need' => $need->id]]);

            if ($project->manager_id !== $request->user()->id) {
                Notify::manager($project, 'need_done', $need);
            }
        }

        return $this->done('projects.needs', $project);
    }

    public function paid(Request $request, Project $project, ProjectPayment $payment): RedirectResponse
    {
        $this->role($request, $project, 'manager');
        abort_unless($payment->project_id === $project->id, 404);
        abort_unless($payment->status === 'due', 409);

        $payment->update(['status' => 'paid']);
        $project->events()->create(['user_id' => $request->user()->id, 'type' => 'payment_paid']);

        return $this->done('projects.files', $project);
    }

    /**
     * لا عمل قبل الانطلاق، ولا تبدأ مرحلة قبل اعتماد ما يُقفل المراحل التي قبلها.
     *
     * @return 'not_started'|'locked'|null
     */
    private function locked(Project $project, ProjectTask $task): ?string
    {
        if ($project->kickoff_date === null || $project->kickoff_date->toDateString() > WorkingDays::today()->toDateString()) {
            return 'not_started';
        }

        $position = $project->phases()->whereKey($task->project_phase_id)->value('position');
        $waiting = $project->gates()->where('phase_position', '<', $position)->where('status', '!=', 'approved')->exists();

        return $waiting ? 'locked' : null;
    }

    private function done(string $route, Project $project): RedirectResponse
    {
        return redirect()->route($route, $project)->with('notice', __('projects.saved'));
    }
}
