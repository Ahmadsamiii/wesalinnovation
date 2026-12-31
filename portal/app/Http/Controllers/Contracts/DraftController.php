<?php

namespace App\Http\Controllers\Contracts;

use App\Models\Contract;
use App\Models\ContractVersion;
use App\Models\Project;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\ContractFacts;
use App\Support\Contracts\Document;
use App\Support\Contracts\Drafts;
use App\Support\Contracts\Flow;
use App\Support\Contracts\Notes;
use App\Support\Contracts\Readiness;
use App\Support\Contracts\Templates;
use App\Support\Contracts\Values;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** صياغة العقد: اختيار الصيغة، ثم تعديل المواد، ثم الإرسال للمراجعة. */
class DraftController extends ContractBaseController
{
    /** صفات من يصوغ العقد. */
    private const DRAFTERS = ['legal', 'admin'];

    public function template(Request $request, Project $project): View|RedirectResponse
    {
        $contract = $this->contract($request, $project);

        if (! $this->drafts($request, $contract)) {
            return redirect()->route('contract.show', $project);
        }

        $locale = in_array($request->query('locale'), Templates::LOCALES, true) ? $request->query('locale') : ($contract->locale ?? 'ar');
        $suggested = $contract->kind ?? Templates::suggested($contract);
        // اسم الصيغة بلغة الشاشة، ونصها وبياناتها بلغة العقد.
        $named = array_column(Templates::all(app()->getLocale()), null, 'key');

        return $this->page('template', 'template', $contract, [
            'kinds' => array_map(fn (array $item): array => [
                'key' => $item['key'], 'name' => $named[$item['key']]['name'] ?? $item['name'], 'about' => $named[$item['key']]['about'] ?? $item['about'],
                'articles' => $item['articles'], 'suggested' => $item['key'] === $suggested,
            ], Templates::all($locale)),
            'values' => Values::rows($contract, $locale), 'locale' => $locale,
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $contract = $this->contract($request, $project, ...self::DRAFTERS);
        $data = $request->validate([
            'kind' => ['required', 'string', 'max:30'], 'locale' => ['required', 'in:'.implode(',', Templates::LOCALES)],
            ...Values::rules($request->input('locale') === 'en' ? 'en' : 'ar'),
        ]);
        Drafts::create($contract, $request->user(), $this->seen($request), $data);

        return redirect()->route('contract.draft', $project)->with('notice', __('contracts.server.notice.created'));
    }

    public function edit(Request $request, Project $project): View|RedirectResponse
    {
        if ($request->boolean('dropped')) {
            session()->now('notice', __('contracts.server.notice.part_dropped'));
        }

        $contract = $this->contract($request, $project);
        $version = $contract->current();

        if ($version === null || ! $this->drafts($request, $contract)) {
            return redirect()->route('contract.show', $project);
        }

        $user = $request->user();
        $notes = $this->openNotes($version, $request);
        $key = $request->query('part');
        // تبدأ الصفحة بأول مادة عليها ملاحظة، ثم أول مادة ناقصة.
        $parts = $this->parts($version, $notes);
        $first = collect($parts)->firstWhere('open', '>', 0) ?? collect($parts)->firstWhere('blank', true) ?? $parts[0];
        $part = Document::part($version->document, is_string($key) ? $key : $first['key']);
        abort_if($part === null, 404);

        return $this->page('draft', 'draft', $contract, [
            'document' => $version->document, 'part' => $part, 'loaded' => Document::fingerprint($part),
            'headBlank' => Document::isHeadBlank($version->document),
            'party' => Readiness::party($contract, $version), 'parts' => $parts, 'notes' => $notes,
            'version' => ['id' => $version->id, 'number' => $version->number],
            'landing' => ContractFacts::waiting($contract, Flow::landing($contract, $user)),
            'sendLabel' => Flow::label($contract, $user), 'ceoVacant' => Flow::needsReason($contract, $user),
        ]);
    }

    public function save(Request $request, Project $project): RedirectResponse|JsonResponse
    {
        $contract = $this->contract($request, $project, ...self::DRAFTERS);
        $data = $this->part($request);
        $loaded = Drafts::save($contract, $request->user(), $this->seen($request), $data);

        if ($data['drop'] ?? false) {
            return $request->expectsJson() ? response()->json(['saved' => true, 'loaded' => $loaded])
                : redirect()->route('contract.draft', $project)->with('notice', __('contracts.server.notice.part_dropped'));
        }

        return $request->expectsJson() ? response()->json(['saved' => true, 'loaded' => $loaded])
            : redirect()->route('contract.draft', [$project, 'part' => $data['part']])->with('notice', __('contracts.server.notice.part'));
    }

    /** ينقل بيانات الجهة بعد تعديلها إلى المسودة القائمة. */
    public function party(Request $request, Project $project): RedirectResponse
    {
        $contract = $this->contract($request, $project, ...self::DRAFTERS);
        $data = $request->validate(Values::rules($contract->locale));
        $restored = Drafts::refreshParty($contract, $request->user(), $this->seen($request), $data['values'] ?? []);
        $notice = $restored === [] ? __('contracts.server.notice.party')
            : __('contracts.server.notice.party_restored', ['parts' => implode(__('contracts.server.place.separator'), $restored)]);

        return redirect()->back()->with('notice', $notice);
    }

    /** زر الإرسال في صفحة المادة يحمل نصها معه، فيُحفظ أولًا. */
    public function send(Request $request, Project $project): RedirectResponse
    {
        $contract = $this->contract($request, $project, ...self::DRAFTERS);
        $user = $request->user();
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:1000']])['reason'] ?? null;

        $dropped = $request->boolean('dropped');

        if ($request->filled('part')) {
            $data = $this->part($request);
            Drafts::save($contract, $user, $this->seen($request), $data);
            $dropped = $dropped || ($data['drop'] ?? false);
        }

        if ($dropped) {
            // المادة المحذوفة لا يعود الرفض إلى صفحتها، والمتصفح لا يرسل صفحة المصدر.
            $request->headers->set('referer', route('contract.draft', $project));
        }

        return $this->toContract(Flow::sendDraft($contract, $user, $this->seen($request), $reason), 'sent');
    }

    private function drafts(Request $request, Contract $contract): bool
    {
        return $contract->step === 'drafting' && ContractAccess::canAct($request->user(), $contract);
    }

    /**
     * @return array<string, mixed>
     */
    private function part(Request $request): array
    {
        return $request->validate([
            'part' => ['required', 'string', 'max:12'], 'loaded' => ['required', 'string', 'max:64'], 'title' => ['nullable', 'string', 'max:200'],
            'blocks' => ['nullable', 'array', 'max:400'], 'blocks.*' => ['nullable', 'string'],
            'cells' => ['nullable', 'array', 'max:20'], 'cells.*' => ['array', 'max:400'], 'cells.*.*' => ['array', 'max:20'],
            'cells.*.*.*' => ['nullable', 'string'],
            'drop' => ['nullable', 'boolean'], 'add' => ['nullable', 'string'], 'remove' => ['nullable', 'array', 'max:400'], 'remove.*' => ['string', 'max:8'],
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function openNotes(ContractVersion $version, Request $request): array
    {
        $notes = Notes::visible($version, $request->user(), true)->whereNull('resolved_at')->whereNotNull('sent_at');

        return array_map(fn (array $note): array => $note + [
            'place' => Document::place($version->document, $note['segments'][0]['u']),
            'part' => explode('.', $note['segments'][0]['u'])[0],
        ], Notes::present($notes, $request->user()));
    }

    /**
     * @param  list<array<string, mixed>>  $notes
     * @return list<array{key: string, label: string, title: string, blank: bool, open: int}>
     */
    private function parts(ContractVersion $version, array $notes): array
    {
        $blanks = Document::blanks($version->document);
        $open = array_count_values(array_column($notes, 'part'));

        return array_map(fn (array $part): array => [
            'key' => $part['key'], 'label' => $part['number'] === null ? $part['title'] : Document::label($part), 'title' => $part['title'],
            'blank' => in_array(Document::label($part), $blanks, true), 'open' => $open[$part['key']] ?? 0,
        ], $version->document['parts']);
    }
}
