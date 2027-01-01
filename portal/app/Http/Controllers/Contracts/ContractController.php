<?php

namespace App\Http\Controllers\Contracts;

use App\Models\Contract;
use App\Models\ContractVersion;
use App\Models\Project;
use App\Models\User;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\ContractFacts;
use App\Support\Contracts\ContractFiles;
use App\Support\Contracts\ContractLog;
use App\Support\Contracts\Details;
use App\Support\Contracts\Document;
use App\Support\Contracts\Flow;
use App\Support\Contracts\NextStep;
use App\Support\Contracts\Notes;
use App\Support\Contracts\Opened;
use App\Support\Contracts\Readiness;
use App\Support\Contracts\Values;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** صفحة العقد: لكل شخص ما يخصه من الخطوة القائمة. */
class ContractController extends ContractBaseController
{
    public function show(Request $request, Project $project): View|RedirectResponse
    {
        $contract = $this->contract($request, $project);
        /** @var User $user */
        $user = $request->user();
        $internal = $this->internal($user, $contract);

        if ($internal && $request->query('view') === 'status') {
            return $this->status($contract, $user);
        }

        if (ContractAccess::canAct($user, $contract)) {
            return $this->act($contract, $user);
        }

        // العميل بعد إرسال بياناته يراها ويطلب تعديلها حتى تصله المسودة.
        return in_array($contract->step, ContractAccess::INTERNAL, true) && ContractAccess::capacities($user, $contract) === ['client']
            ? $this->page('details-sent', 'details_sent', $contract, ['details' => $contract->details])
            : $this->status($contract, $user);
    }

    public function read(Request $request, Project $project): View
    {
        $contract = $this->contract($request, $project);
        $version = $this->version($contract, $request->user());
        $document = $version->document;

        if ($contract->isDone()) {
            $locale = $document['locale'];
            $date = Values::date($contract->effective_at, $locale);
            $document = Document::dated($document, (string) $contract->number, $date);
            array_unshift($document['summary'],
                [__('contracts.server.summary.number', [], $locale), $contract->number], [__('contracts.server.summary.effective', [], $locale), $date]);
        }

        return $this->page('read', 'read', $contract, ['document' => $document]);
    }

    public function pdf(Request $request, Project $project): StreamedResponse
    {
        return $this->deliver($request, $project, 'attachment');
    }

    /** الملف نفسه بلا تنزيل، ليُعرض داخل إطار المعاينة في صفحة العقد. */
    public function file(Request $request, Project $project): StreamedResponse
    {
        return $this->deliver($request, $project, 'inline');
    }

    private function deliver(Request $request, Project $project, string $disposition): StreamedResponse
    {
        $contract = $this->contract($request, $project);
        $version = $this->version($contract, $request->user());
        $headers = ['Content-Type' => 'application/pdf'];

        if ($contract->isDone()) {
            abort_unless(Storage::disk('local')->exists((string) $contract->signed_path), 404);

            return Storage::disk('local')->response($contract->signed_path, ContractFiles::signedName($contract), $headers, $disposition);
        }

        $pdf = app(ContractFiles::class)->draft($version);

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf;
        }, ContractFiles::draftName($version), $headers, $disposition);
    }

    public function request(Request $request, Project $project): RedirectResponse
    {
        $contract = $this->contract($request, $project, 'pm', 'admin');
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000'], 'reason' => ['nullable', 'string', 'max:1000']]);

        $moved = Flow::request($contract, $request->user(), $this->seen($request), $data);
        $self = ContractAccess::draftsOwn($request->user(), $moved);

        return $this->toContract($moved, $self ? 'started' : 'requested');
    }

    private function act(Contract $contract, User $user): View|RedirectResponse
    {
        return match ($contract->step) {
            'details' => $this->page('details-form', 'details', $contract, [
                'details' => Details::current($contract, $user),
                'returnedNote' => $contract->details?->status === 'returned' ? $contract->details->note : null,
            ]),
            'request' => $this->page('request', 'request', $contract, [
                'details' => $contract->details, 'legalVacant' => ContractAccess::legalVacant(),
                'own' => ContractAccess::draftsOwn($user, $contract),
                'changeNote' => $contract->details?->status === 'change_requested' ? $contract->details->note : null,
            ]),
            'drafting' => $this->drafting($contract, $user),
            'client_review' => $this->review($contract, $user, 'client'),
            'pm_review' => $this->review($contract, $user, 'pm'),
            'ceo_approval' => $this->review($contract, $user, 'ceo'),
            default => redirect()->route('contract.sign', $contract->project_id),
        };
    }

    /** من يصوغ العقد يبدأ بالصيغة، ثم بالمواد، وبعد عودته بملاحظات يبدأ بها. */
    private function drafting(Contract $contract, User $user): View|RedirectResponse
    {
        $version = $contract->current();

        if ($version !== null && Notes::visible($version, $user, true)->isNotEmpty()) {
            return $this->review($contract, $user, 'legal');
        }

        return redirect()->route($version === null ? 'contract.template' : 'contract.draft', $contract->project_id)
            ->with(array_filter(['notice' => session('notice'), 'error' => session('error')]));
    }

    /** @param  'client'|'pm'|'ceo'|'legal'  $mode */
    private function review(Contract $contract, User $user, string $mode): View
    {
        $version = $contract->current();
        $internal = $mode !== 'client';

        if (! $internal) {
            Opened::record($contract, $user, (string) $version->sharedNumber());
        }

        return $this->page('review', 'review_'.$mode, $contract, [
            'document' => $version->document, 'mode' => $mode,
            'version' => ['id' => $version->id, 'number' => $internal ? $version->number : $version->sharedNumber()],
            'notes' => Notes::present(Notes::visible($version, $user, $internal), $user),
            'approveLabel' => Flow::label($contract, $user),
            'landing' => ContractFacts::waiting($contract, Flow::landing($contract, $user)),
            'help' => __('contracts.server.help.'.(['client' => 'client', 'legal' => 'legal'][$mode] ?? 'staff')),
            'ceoVacant' => $internal && Flow::needsReason($contract, $user),
            'party' => $mode === 'legal' ? Readiness::party($contract, $version) : null,
        ]);
    }

    private function status(Contract $contract, User $user): View
    {
        $internal = $this->internal($user, $contract);
        $asked = $contract->details?->status === 'change_requested' && in_array($contract->step, ContractAccess::INTERNAL, true);
        $manages = array_intersect(['pm', 'admin'], ContractAccess::capacities($user, $contract)) !== [];

        return $this->page('status', 'status', $contract, [
            // سجل العقد لمدير المشروع وحده، لا يراه غيره ولا مدير النظام.
            'log' => in_array('pm', ContractAccess::capacities($user, $contract), true) ? ContractLog::of($contract, $internal) : null, 'next' => NextStep::of($contract, $user, $internal),
            'download' => $contract->isDone() && ! $contract->isOutside(), 'outside' => $contract->isOutside(),
            'details' => $internal && $contract->details?->isSent() ? $contract->details : null,
            'changeNote' => $internal && $asked ? $contract->details->note : null,
            'canReturn' => $manages && Details::canReturn($contract), 'canReopen' => $manages && $contract->step === 'client_sign',
        ]);
    }

    /** النسخة التي يحق لهذا المستخدم قراءتها. المطّلع يقرأ العقد بعد توقيعه. */
    private function version(Contract $contract, User $user): ContractVersion
    {
        $capacities = ContractAccess::capacities($user, $contract);
        abort_if($capacities === ['viewer'] && ! $contract->isDone(), 403);
        // آخر مسودة ليست العقد الذي وُقّع خارج البوابة.
        abort_if($contract->isOutside(), 404);
        $version = $contract->isDone() || ! ContractAccess::isInternal($capacities) ? $contract->shared() : $contract->current();
        abort_if($version === null, 404);

        return $version;
    }
}
