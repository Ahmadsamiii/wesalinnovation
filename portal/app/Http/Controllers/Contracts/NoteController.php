<?php

namespace App\Http\Controllers\Contracts;

use App\Models\Contract;
use App\Models\ContractNote;
use App\Models\ContractVersion;
use App\Models\Project;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\ContractRefused;
use App\Support\Contracts\Document;
use App\Support\Contracts\Flow;
use App\Support\Contracts\Notes;
use App\Support\Contracts\StepMoved;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** ملاحظات المراجعين على النص، ومعالجتها عند من يصوغ العقد. كل الردود JSON. */
class NoteController extends ContractBaseController
{
    private const REVIEWS = ['pm_review', 'ceo_approval', 'client_review'];

    /** حد ما يكتبه شخص قبل الإرسال. */
    private const LIMIT = 300;

    public function store(Request $request, Project $project): JsonResponse
    {
        $contract = $this->contract($request, $project);
        $data = $this->input($request);
        $user = $request->user();
        $note = null;

        Flow::run($contract, self::REVIEWS, null, function (Contract $locked) use ($data, $user, &$note): void {
            Flow::mustAct($user, $locked);
            $version = $this->reviewed($locked, $data['version']);

            if (Notes::unsent($locked, $user)->count() >= self::LIMIT) {
                throw new ContractRefused('notes_unsent');
            }

            $note = $locked->notes()->create([
                'contract_version_id' => $version->id, 'author_id' => $user->id, 'author_role' => ContractAccess::role($user, $locked),
                'kind' => $data['kind'], 'segments' => Notes::segments($version->document, $data['segments']), 'body' => trim($data['body']),
            ]);
        });

        return response()->json(['note' => $this->shape($note, $request)], 201);
    }

    public function update(Request $request, Project $project, ContractNote $note): JsonResponse
    {
        $contract = $this->own($request, $project, $note);
        $data = $this->input($request);
        Flow::run($contract, self::REVIEWS, null, function (Contract $locked) use ($request, $data, $note): void {
            Flow::mustAct($request->user(), $locked);
            $version = $this->reviewed($locked, $data['version']);
            $this->mustBeUnsent($note);
            $note->update(['kind' => $data['kind'], 'segments' => Notes::segments($version->document, $data['segments']), 'body' => trim($data['body'])]);
        });

        return response()->json(['note' => $this->shape($note, $request)]);
    }

    public function destroy(Request $request, Project $project, ContractNote $note): JsonResponse
    {
        $contract = $this->own($request, $project, $note);
        Flow::run($contract, self::REVIEWS, null, function (Contract $locked) use ($request, $note): void {
            Flow::mustAct($request->user(), $locked);
            $this->mustBeUnsent($note);
            $note->delete();
        });

        return response()->json(['deleted' => true]);
    }

    /** يطبق التعديل المقترح في النص، أو يسجل أن الملاحظة عولجت. */
    public function resolve(Request $request, Project $project, ContractNote $note): JsonResponse
    {
        $contract = $this->contract($request, $project, 'legal', 'admin');
        abort_unless($note->contract_id === $contract->id, 404);
        $action = $request->validate(['action' => ['required', 'in:apply,done']])['action'];
        $user = $request->user();
        $version = null;

        Flow::run($contract, ['drafting'], null, function (Contract $locked) use ($note, $action, $user, &$version): void {
            Flow::mustAct($user, $locked);
            $note->refresh();
            $version = $locked->current();

            if ($note->contract_version_id !== $version?->id || $note->resolved_at !== null || $note->sent_at === null) {
                throw new StepMoved;
            }

            $action === 'apply' ? Notes::apply($note, $version, $user) : Notes::close($note, 'done', $user);
        });

        return response()->json([
            'notes' => Notes::present(Notes::visible($version, $user, true), $user), 'units' => Document::units($version->document),
        ]);
    }

    /**
     * @return array{version: int, kind: string, segments: array<int, mixed>, body: string}
     */
    private function input(Request $request): array
    {
        return $request->validate([
            'version' => ['required', 'integer'], 'kind' => ['required', 'in:note,edit'], 'body' => ['required', 'string', 'max:2000'],
            'segments' => ['required', 'array', 'max:60'], 'segments.*.u' => ['required', 'string', 'max:40'],
            'segments.*.a' => ['required', 'integer', 'min:0'], 'segments.*.b' => ['required', 'integer', 'min:1'],
        ]);
    }

    /** ملاحظة كاتبها. ملاحظة غيره لا يُعرف بوجودها. */
    private function own(Request $request, Project $project, ContractNote $note): Contract
    {
        $contract = $this->contract($request, $project);
        abort_unless($note->contract_id === $contract->id && $note->author_id === $request->user()->id, 404);

        return $contract;
    }

    private function mustBeUnsent(ContractNote $note): void
    {
        if ($note->refresh()->sent_at !== null) {
            throw new StepMoved;
        }
    }

    private function reviewed(Contract $contract, int $id): ContractVersion
    {
        $version = $contract->current();

        return $version?->id === $id ? $version : throw new StepMoved;
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(ContractNote $note, Request $request): array
    {
        return Notes::present($note->newCollection([$note->load('author')]), $request->user())[0];
    }
}
