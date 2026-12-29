<?php

namespace App\Support\Contracts;

use App\Enums\AuditAction;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** الصيغ الست الأصلية من resources/contracts، وما عُدّل منها أو أُضيف إليها من الشاشة. */
class Templates
{
    public const KINDS = ['platform', 'app', 'design', 'consult', 'training', 'event'];

    public const LOCALES = ['ar', 'en'];

    /** كلمات في اسم المشروع ترجّح الصيغة. الأولى للمنصات حين لا يطابق شيء. */
    private const HINTS = [
        'app' => '/تطبيق|\bapp\b/iu', 'design' => '/تصميم|هوية|\bdesign\b/iu', 'consult' => '/استشار|تحول رقمي|consult/iu',
        'training' => '/تدريب|دورة|training/iu', 'event' => '/فعالية|ملتقى|مؤتمر|هاكاثون|event|conference|hackathon/iu',
    ];

    /** مسارها مفتاح مثل «platform-ar»: اسم الصيغة ثم لغتها. */
    public static function find(string $key): ?array
    {
        if (preg_match('/^([a-z0-9]{1,30})-(ar|en)$/D', $key, $found) !== 1) {
            return null;
        }

        return self::get($found[1], $found[2]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(string $slug, string $locale): ?array
    {
        $row = ContractTemplate::where(['slug' => $slug, 'locale' => $locale])->first();

        if ($row !== null) {
            return self::entry($slug, $row->document, $row);
        }

        return in_array($slug, self::KINDS, true) ? self::entry($slug, self::shipped($slug, $locale)) : null;
    }

    /**
     * صيغ لغة واحدة: الأصلية ثم المضافة.
     *
     * @return list<array<string, mixed>>
     */
    public static function all(string $locale): array
    {
        $added = ContractTemplate::where('locale', $locale)->whereNotIn('slug', self::KINDS)->orderBy('id')->pluck('slug')->all();

        return array_map(fn (string $slug): array => self::get($slug, $locale), [...self::KINDS, ...$added]);
    }

    public static function suggested(Contract $contract): string
    {
        $name = $contract->project->name.' '.$contract->project->name_en;

        foreach (self::HINTS as $kind => $pattern) {
            if (preg_match($pattern, $name) === 1) {
                return $kind;
            }
        }

        return 'platform';
    }

    /**
     * يحفظ الصيغة. العقود القائمة لا تتغير: لكل منها نسخته.
     *
     * @param  array<string, mixed>  $template
     * @param  array<string, mixed>  $document
     */
    private static function save(array $template, array $document, User $by): void
    {
        ContractTemplate::updateOrCreate(
            ['slug' => $template['slug'], 'locale' => $document['locale']],
            ['kind' => $document['kind'], 'name' => $document['label'], 'document' => $document, 'updated_by' => $by->id],
        );
    }

    /**
     * يعدّل جزءًا من الصيغة كما قرأه صاحبه، ويُحفظ من عدّلها ومتى.
     *
     * @param  array<string, mixed>  $data  part وloaded وname وtitle وblocks وcells
     */
    public static function change(string $id, array $data, User $by): void
    {
        DB::transaction(function () use ($id, $data, $by): void {
            ContractTemplate::where('slug', Str::beforeLast($id, '-'))->lockForUpdate()->get();
            $found = self::find($id);
            PartMoved::unlessSame(Document::part($found['document'], $data['part']), $data['loaded'], route('contracts.templates.edit', [$id, 'part' => $data['part']]));
            $document = PartEditor::apply($found['document'], $data);
            [$old, $new] = [self::fields($found['document']), self::fields($document)];

            if (array_diff($old, $new) !== [] || array_diff($new, $old) !== []) {
                throw new ContractRefused('slots');
            }

            self::save($found, array_replace($document, ['label' => $data['name']], $found['custom'] ? ['name' => $data['name']] : []), $by);
            Audit::record(AuditAction::ContractTemplateSaved, $by, meta: ['template' => $id, 'part' => $data['part'], 'by' => $by->id]);
        }, 3);
    }

    /** صيغة جديدة تبدأ نسخة من صيغة قائمة. */
    public static function add(string $kind, string $locale, string $name, User $by): string
    {
        $slug = 'x'.Str::lower(Str::random(10));
        Audit::record(AuditAction::ContractTemplateAdded, $by, meta: ['template' => $slug.'-'.$locale, 'from' => $kind, 'by' => $by->id]);
        self::save(['slug' => $slug], array_replace(self::get($kind, $locale)['document'], ['label' => $name, 'name' => $name]), $by);

        return $slug.'-'.$locale;
    }

    /**
     * الخانات التي تستعملها الصيغة.
     *
     * @param  array<string, mixed>  $document
     * @return list<string>
     */
    public static function fields(array $document): array
    {
        preg_match_all('/\{\{(\w+)\}\}/', json_encode($document, JSON_UNESCAPED_UNICODE), $found);

        return array_values(array_unique($found[1]));
    }

    /**
     * @return array<string, mixed>
     */
    private static function shipped(string $kind, string $locale): array
    {
        return File::json(resource_path("contracts/$kind.$locale.json"), JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private static function entry(string $slug, array $document, ?ContractTemplate $row = null): array
    {
        return [
            'id' => $slug.'-'.$document['locale'], 'key' => $slug, 'slug' => $slug, 'locale' => $document['locale'],
            'name' => $document['label'], 'about' => $document['about'], 'custom' => ! in_array($slug, self::KINDS, true),
            'articles' => collect($document['parts'])->where('kind', 'article')->whereNotNull('number')->count(),
            'updated' => $row?->updated_at, 'document' => $document,
        ];
    }
}
