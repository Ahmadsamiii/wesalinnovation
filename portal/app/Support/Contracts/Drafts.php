<?php

namespace App\Support\Contracts;

use App\Models\Contract;
use App\Models\ContractNote;
use App\Models\ContractVersion;
use App\Models\User;

/** نسخ العقد عند من يصوغه: إنشاؤها من الصيغة، وتعديل نصها، ونسخة العمل بعد الملاحظات. */
class Drafts
{
    public const MAX_TEXT = 6000;

    /**
     * ينشئ المسودة من الصيغة. إن وُجدت مسودة سابقة تحل الجديدة محلها، وتُعاد الملاحظات المفتوحة إلى نصوصها.
     *
     * @param  array{kind: string, locale: string, values?: array<string, ?string>}  $data
     */
    public static function create(Contract $contract, User $by, ?string $seen, array $data): Contract
    {
        return Flow::run($contract, ['drafting'], $seen, function (Contract $locked) use ($by, $data): void {
            Flow::mustAct($by, $locked);
            $template = Templates::get($data['kind'], $data['locale']) ?? throw new ContractRefused('template');
            $values = Values::resolve($locked, $data['locale'], $data['values'] ?? []);
            $document = DocumentBuilder::build($locked->project, $template['document'], $values);
            $previous = $locked->current();
            $version = self::version($locked, $by, [
                'document' => $document, 'values' => $values, 'slots' => DocumentBuilder::slots($locked->project, $template['document']),
            ]);
            $locked->update(['kind' => $document['kind'], 'locale' => $document['locale'], 'drafter_id' => $by->id]);
            Flow::log($locked, $previous === null ? 'draft_created' : 'draft_replaced', $by, [
                'role' => ContractAccess::role($by, $locked), 'version' => $version->number, 'template' => $template['id'],
            ]);

            if ($previous !== null) {
                Notes::move($previous, $version);
            }
        });
    }

    /** نسخة العمل: النص نفسه، والملاحظات المفتوحة في مواضعها. */
    public static function next(Contract $contract, ContractVersion $from, User $by): ContractVersion
    {
        $version = self::version($contract, $by, $from->only('document', 'values', 'slots'));
        Notes::move($from, $version);

        return $version;
    }

    /** بداية الصياغة. ما سبق إرساله لا يُعدَّل، فيستمر العمل على نسخة تليه. */
    public static function begin(Contract $contract, User $by): void
    {
        $current = $contract->current();

        if ($current?->sent_at !== null) {
            self::next($contract, $current, $by);
        }
    }

    /** النسخة التي يعمل عليها من يصوغ العقد. نص النسخة المرسلة لا يتغير. */
    public static function working(Contract $contract): ContractVersion
    {
        $version = $contract->current() ?? throw new ContractRefused('no_draft');

        return $version->sent_at === null ? $version : throw new StepMoved;
    }

    /**
     * يحفظ تعديل جزء واحد، فلا يمس حفظٌ ما عدّله غيره في جزء آخر، ولا يُحفظ على نص تغيّر بعد فتحه.
     *
     * @param  array<string, mixed>  $data  part وloaded وtitle وblocks وcells وadd وremove
     * @return string بصمة الجزء بعد حفظه
     */
    public static function save(Contract $contract, User $by, ?string $seen, array $data): string
    {
        $loaded = '';
        Flow::run($contract, ['drafting'], $seen, function (Contract $locked) use ($by, $data, &$loaded): void {
            Flow::mustAct($by, $locked);
            $version = self::working($locked);
            $before = $version->document;
            self::keepNotes($version, $data);
            PartMoved::unlessSame(Document::part($before, $data['part']), $data['loaded'], route('contract.draft', [$locked->project_id, 'part' => $data['part']]));
            $version->update(['document' => PartEditor::apply($before, $data)]);
            Notes::anchor($version, $before);
            $left = Document::part($version->document, $data['part']);
            $loaded = $left === null ? '' : Document::fingerprint($left);
        });

        return $loaded;
    }

    /** مادة عليها ملاحظات لم تُعالج لا تُحذف، فتبقى الملاحظة بلا مكان تُرى فيه. */
    private static function keepNotes(ContractVersion $version, array $data): void
    {
        if (! ($data['drop'] ?? false)) {
            return;
        }

        $open = ContractNote::where('contract_version_id', $version->id)->whereNull('resolved_at')->get()
            ->contains(fn (ContractNote $note): bool => collect($note->segments)->contains(fn (array $segment): bool => str_starts_with($segment['u'], $data['part'].'.')));

        if ($open) {
            throw new ContractRefused('part_notes');
        }
    }

    /**
     * ينقل ما عدّله العميل في بيانات الجهة إلى المسودة القائمة.
     *
     * @param  array<string, ?string>  $written
     * @return list<string> أجزاء عاد فيها نص الصيغة مكان تعديل سابق
     */
    public static function refreshParty(Contract $contract, User $by, ?string $seen, array $written): array
    {
        $restored = [];
        Flow::run($contract, ['drafting'], $seen, function (Contract $locked) use ($by, $written, &$restored): void {
            Flow::mustAct($by, $locked);
            $version = self::working($locked);
            $restored = PartyData::refresh($locked, $version, $written);
            Flow::log($locked, 'party_refreshed', $by, ['role' => ContractAccess::role($by, $locked), 'version' => $version->number]);
        });

        return $restored;
    }

    /**
     * @param  array{document: array<string, mixed>, values: array<string, mixed>, slots: ?array<string, mixed>}  $content
     */
    private static function version(Contract $contract, User $by, array $content): ContractVersion
    {
        return $contract->versions()->create($content + [
            'number' => (int) $contract->versions()->max('number') + 1, 'created_by' => $by->id,
        ]);
    }
}
