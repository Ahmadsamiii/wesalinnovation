<?php

namespace App\Http\Controllers\Engagements;

use App\Models\Engagement;
use App\Models\Project;
use App\Models\User;
use App\Support\Engagements\EngagementAccess;
use App\Support\Engagements\EngagementDrafts;
use App\Support\Engagements\EngagementFlow;
use App\Support\Engagements\EngagementForm;
use App\Support\Engagements\EngagementInput;
use App\Support\Engagements\EngagementMoved;
use App\Support\ProjectAccess;
use App\Support\Roles\RoleTitles;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** نموذج عقد الخدمات عند مدير المشروع: كتابته، وحفظه ناقصًا، وإرساله بعد اكتماله. */
class DraftController extends EngagementBaseController
{
    public function create(Request $request, Project $project): View
    {
        $user = $this->manager($request, $project);

        return view('engagements.form', EngagementForm::data($project, $user));
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $user = $this->manager($request, $project);
        $engagement = EngagementDrafts::create($project, $user, $this->input($request, $project), $request->file('proof'));

        return $this->saved($request, $engagement);
    }

    public function edit(Request $request, Engagement $engagement): View
    {
        $user = $this->writer($request, $engagement);

        return view('engagements.form', EngagementForm::data($engagement->project, $user, $engagement));
    }

    public function update(Request $request, Engagement $engagement): RedirectResponse
    {
        $user = $this->writer($request, $engagement);
        $input = $this->input($request, $engagement->project);

        return $this->saved($request, EngagementDrafts::update($engagement, $user, $input, $this->seen($request) + ['proof' => $request->file('proof')]));
    }

    public function send(Request $request, Engagement $engagement): RedirectResponse
    {
        $user = $this->open($request, $engagement);
        $sent = EngagementFlow::send($engagement, $user, $this->seen($request));

        return redirect()->route('engagements.show', $sent->id)->with('notice', RoleTitles::fit(__('engagements.ui.notice.sent.'.$sent->step), $sent->project->manager));
    }

    /** مدير المشروع وحده يضيف عقدًا. وغيره من أهل المشروع يُجاب 403، ومن خارجه 404. */
    private function manager(Request $request, Project $project): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_if(ProjectAccess::role($user, $project) === null, 404);
        abort_unless(ProjectAccess::manages($user, $project), 403);

        return $user;
    }

    /** من يعدّل المسودة. وعقد أُرسل من صفحة أخرى يُفتح على حالته الحالية. */
    private function writer(Request $request, Engagement $engagement): User
    {
        $user = $this->open($request, $engagement);

        if (! EngagementAccess::canAct($user, $engagement, 'edit')) {
            abort_if(array_intersect(['pm', 'admin'], EngagementAccess::capacities($user, $engagement)) === [], 403);

            throw new EngagementMoved;
        }

        return $user;
    }

    /**
     * المتصفح لا يعيد الملف المختار بعد خطأ في حقل آخر، فيُقال ذلك بجانب حقله.
     *
     * @return array<string, mixed>
     */
    private function input(Request $request, Project $project): array
    {
        try {
            return EngagementInput::read($request, $project);
        } catch (ValidationException $error) {
            $request->hasFile('proof') && ! array_key_exists('proof', $error->errors()) && $request->session()->flash('proof_again', true);

            throw $error;
        }
    }

    private function saved(Request $request, Engagement $engagement): RedirectResponse
    {
        $route = $request->input('then') === 'preview' ? 'engagements.show' : 'engagements.edit';

        return redirect()->route($route, $engagement->id)->with('notice', __('engagements.ui.notice.saved'));
    }
}
