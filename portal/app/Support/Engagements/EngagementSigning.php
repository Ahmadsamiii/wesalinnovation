<?php

namespace App\Support\Engagements;

use App\Enums\PortalSystem;
use App\Models\Engagement;
use App\Models\User;
use App\Support\Contracts\Document;
use App\Support\Contracts\Roster;
use App\Support\Contracts\Values;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * توقيع الطرفين: الشركة أولًا ثم مقدم الخدمة، وكل توقيع بعد رمز يصل إلى بريد صاحبه. توقيع المدير
 * التنفيذي هو اعتماده أيضًا، وبالتوقيع الثاني يصبح العقد نافذًا.
 */
class EngagementSigning
{
    /** خطوات التوقيع وحدها، فلها محاولات أكثر عند التزاحم على رقم العقد. */
    public const STEPS = ['ceo', 'person'];

    private const KEY = 'engagement_signing';

    private const PREFIX = 'WI-S-';

    /** الطرف الذي يوقّع في الخطوة القائمة، أو لا شيء. */
    public static function party(Engagement $engagement): ?string
    {
        return ['ceo' => 'company', 'person' => 'person'][$engagement->step] ?? null;
    }

    /** غرض الرمز: يوقّع هذا العقد وحده، لا رمز دخول ولا رمز عقد آخر. */
    public static function purpose(Engagement $engagement): string
    {
        return 'engagement.'.$engagement->id;
    }

    /**
     * يُحفظ الرسم في الجلسة حتى يُدخل صاحبه الرمز، ولا يُعد توقيعًا قبله.
     *
     * @param  array<string, mixed>  $strokes
     */
    public static function hold(Engagement $engagement, int $versionId, array $strokes): void
    {
        session()->put(self::KEY, ['engagement' => $engagement->id, 'step' => $engagement->step, 'version' => $versionId, 'strokes' => $strokes]);
    }

    /**
     * @return array{engagement: int, step: string, version: int, strokes: array<string, mixed>}|null
     */
    public static function held(Engagement $engagement): ?array
    {
        $held = session(self::KEY);

        return ($held['engagement'] ?? null) === $engagement->id && $held['step'] === $engagement->step
            && $held['version'] === $engagement->current_version_id ? $held : null;
    }

    /** رُسم التوقيع على نسخة أُعيدت أو خطوة انتهت: لا يُوقَّع به غيرها. */
    public static function outdated(Engagement $engagement): bool
    {
        return session(self::KEY.'.engagement') === $engagement->id && self::held($engagement) === null;
    }

    public static function forget(): void
    {
        session()->forget(self::KEY);
    }

    /**
     * الموقّع في الخطوة القائمة كما يُحفظ في العقد، بلغته.
     *
     * @return array{name: string, title: string, entity: string}
     */
    public static function signer(Engagement $engagement): array
    {
        return self::party($engagement) === 'person' ? self::person($engagement) : self::company($engagement->locale);
    }

    /**
     * الموقّع كما يظهر في الشاشة: الشركة بلغة الواجهة، ومقدم الخدمة كما كُتب في العقد.
     *
     * @return array{name: string, title: string, entity: string}
     */
    public static function shown(Engagement $engagement): array
    {
        return self::party($engagement) === 'person' ? self::person($engagement) : self::company(app()->getLocale());
    }

    /**
     * مقدم الخدمة موقّعًا: الفرد باسمه وصفته «مقدم الخدمة»، والمنشأة باسم من يمثلها وصفته.
     *
     * @return array{name: string, title: string, entity: string}
     */
    public static function person(Engagement $engagement): array
    {
        $input = $engagement->input;
        $entity = (string) EngagementInput::name($input, $engagement->locale);

        return $engagement->isPerson()
            ? ['name' => $entity, 'title' => __('engagements.server.text.provider', [], $engagement->locale), 'entity' => $entity]
            : ['name' => $input['rep_name'], 'title' => $input['rep_title'], 'entity' => $entity];
    }

    /** لا أحد مُنح دور المدير التنفيذي باسمه: التوقيع متوقف حتى يُمنح. */
    public static function blocked(Engagement $engagement, Roster $roster = new Roster): bool
    {
        return $engagement->step === 'ceo' && $roster->expected(PortalSystem::Management, 'ceo', 'granted')->isEmpty();
    }

    /** عقد مضت مدته وهو ينتظر التوقيع لا ينفذ. يعود إلى مدير المشروع لتاريخ بداية جديد. */
    public static function mustBeInTime(Engagement $engagement): void
    {
        if ($engagement->isOver()) {
            throw new EngagementRefused('past');
        }
    }

    /**
     * يُستدعى بعد التحقق من الرمز.
     *
     * @param  array{step: string, version: int, strokes: array<string, mixed>}  $held
     */
    public static function sign(Engagement $engagement, User $by, array $held, Request $request): Engagement
    {
        $path = null;

        try {
            $moved = EngagementFlow::run($engagement, self::STEPS, $held, function (Engagement $locked) use ($by, $held, $request, &$path): void {
                EngagementFlow::mustAct($by, $locked, 'sign');
                self::mustBeInTime($locked);
                self::record($locked, $by, $held['strokes'], $request);
                self::party($locked) === 'company' ? self::first($locked, $by) : self::complete($locked, $by, $path);
            });
        } catch (Throwable $error) {
            $path === null || Storage::disk('local')->delete($path);

            throw $error;
        }

        $moved->isDone() ? EngagementMails::signed($moved) : EngagementMails::entered($moved, $by);

        return $moved;
    }

    /**
     * الاسم الرسمي المطبوع في العقد، لا اسم الحساب. ومن وقّع محفوظ في user_id.
     *
     * @return array{name: string, title: string, entity: string}
     */
    private static function company(string $locale): array
    {
        $company = config('company.'.$locale);

        return ['name' => $company['ceo']['name'], 'title' => $company['ceo']['title'], 'entity' => $company['name']];
    }

    /**
     * @param  array<string, mixed>  $strokes
     */
    private static function record(Engagement $engagement, User $by, array $strokes, Request $request): void
    {
        $engagement->signatures()->create(self::signer($engagement) + [
            'engagement_version_id' => $engagement->current_version_id, 'party' => self::party($engagement), 'user_id' => $by->id, 'strokes' => $strokes,
            'ip_address' => $request->ip(), 'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
            'document_hash' => Document::hash($engagement->version->document), 'signed_at' => now(),
        ]);
    }

    /** اعتماد المدير التنفيذي وتوقيعه، وبعدهما يصل العقد إلى مقدم الخدمة في حسابه. */
    private static function first(Engagement $engagement, User $by): void
    {
        EngagementLog::write($engagement, 'ceo_signed', $by, ['version' => $engagement->version->number]);
        EngagementAccounts::invite($engagement, $by);
        EngagementFlow::enter($engagement, 'person');
    }

    /**
     * التوقيع الأخير يُتم العقد: رقمه وتاريخه وملفه الموقّع وبصمته، ودخول صاحبه إلى المشروع. ويعيد
     * مسار الملف ليُحذف إن تعذّر الحفظ. الملف لا يدخل ملفات المشروع، فلا يصل إلى العميل.
     */
    private static function complete(Engagement $engagement, User $by, ?string &$path): void
    {
        $number = self::number();
        $document = $engagement->version->document;
        $pdf = app(EngagementFiles::class)->signed($engagement, Document::dated($document, $number, Values::date(now(), $document['locale'])));
        // إعادة المعاملة تكتب ملفًا جديدًا، فلا يبقى ملف المحاولة السابقة.
        $path === null || Storage::disk('local')->delete($path);
        $path = 'engagements/'.$engagement->project_id.'/signed/'.Str::random(40);
        throw_unless(Storage::disk('local')->put($path, $pdf), RuntimeException::class, 'File write failed.');

        EngagementLog::write($engagement, 'person_signed', $by);
        $engagement->update(['number' => $number, 'effective_at' => now(), 'signed_path' => $path, 'signed_hash' => hash('sha256', $pdf)]);
        EngagementFlow::enter($engagement, 'done');
        EngagementAccounts::open($engagement, $by);
    }

    /** أرقام السنة متصلة: WI-S-2027-0001. يُستدعى والمعاملة قائمة، والمفتاح الفريد يمنع التكرار. */
    private static function number(): string
    {
        $prefix = self::PREFIX.now('Asia/Riyadh')->year.'-';
        $last = Engagement::where('number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('number')->value('number');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 4, '0', STR_PAD_LEFT);
    }
}
