<?php

namespace App\Support\Contracts;

use App\Enums\PortalSystem;
use App\Models\Contract;
use App\Models\ContractVersion;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** توقيع الطرفين: كل توقيع بعد رمز يصل إلى بريد صاحبه، وبالثاني يصبح العقد نافذًا. */
class Signing
{
    private const KEY = 'contract_signing';

    /** الطرف الذي يوقّع في الخطوة القائمة، أو لا شيء. */
    public static function party(Contract $contract): ?string
    {
        return ['client_sign' => 'client', 'ceo_sign' => 'company'][$contract->step] ?? null;
    }

    /** يُحفظ الرسم في الجلسة حتى يُدخل صاحبه الرمز، ولا يُعد توقيعًا قبله. */
    public static function hold(Contract $contract, int $versionId, array $strokes): void
    {
        session()->put(self::KEY, ['contract' => $contract->id, 'step' => $contract->step, 'version' => $versionId, 'seal' => ClientSeal::mark($contract), 'strokes' => $strokes]);
    }

    /**
     * @return array{contract: int, step: string, version: int, seal: string, strokes: array<string, mixed>}|null
     */
    public static function held(Contract $contract): ?array
    {
        $held = session(self::KEY);

        return ($held['contract'] ?? null) === $contract->id && $held['step'] === $contract->step
            && $held['version'] === $contract->shared_version_id ? $held : null;
    }

    public static function forget(): void
    {
        session()->forget(self::KEY);
    }

    /**
     * @return array{name: string, title: string, entity: string}
     */
    public static function signer(Contract $contract): array
    {
        $locale = $contract->locale ?? 'ar';

        if (self::party($contract) === 'client') {
            return PartyData::signatory($contract, $contract->shared());
        }

        // الاسم الرسمي المطبوع في العقد، لا اسم الحساب. ومن وقّع محفوظ في user_id.
        $company = config('company.'.$locale);

        return ['name' => $company['ceo']['name'], 'title' => $company['ceo']['title'], 'entity' => $company['name']];
    }

    /**
     * الموقّع كما يظهر في الشاشة: بلغة الواجهة. وما يُحفظ مع التوقيع بلغة العقد من signer().
     *
     * @return array{name: string, title: string, entity: string}
     */
    public static function shown(Contract $contract): array
    {
        $company = config('company.'.app()->getLocale());

        return self::party($contract) === 'client'
            ? self::signer($contract)
            : ['name' => $company['ceo']['name'], 'title' => $company['ceo']['title'], 'entity' => $company['name']];
    }

    /**
     * @param  array{step: string, version: int, seal: string, strokes: array<string, mixed>}  $held
     */
    public static function sign(Contract $contract, User $by, array $held, Request $request): Contract
    {
        $path = null;

        try {
            $moved = Flow::run($contract, ['client_sign', 'ceo_sign'], $held['step'], function (Contract $locked) use ($by, $held, $request, &$path): void {
                Flow::mustAct($by, $locked);
                $version = $locked->shared();

                if ($version === null || $version->id !== $held['version']) {
                    throw new StepMoved;
                }

                $party = self::party($locked);
                self::sameSeal($locked, $held['seal'] ?? '');
                self::record($locked, $by, $held['strokes'], $request);
                $party === 'client' ? self::first($locked, $by) : self::complete($locked, $by, $version, $path);
            });
        } catch (Throwable $error) {
            $path === null || Storage::disk('local')->delete($path);

            throw $error;
        }

        ContractMails::entered($moved, $by);

        return $moved;
    }

    /** المدير التنفيذي يوقّع على الختم الذي رآه. فإن غيّره العميل بعدها يُفتح العقد من جديد. */
    public static function sameSeal(Contract $contract, string $seen): void
    {
        if (self::party($contract) === 'company' && ClientSeal::mark($contract) !== $seen) {
            throw new StepMoved;
        }
    }

    /** لا أحد مُنح دور المدير التنفيذي باسمه: التوقيع متوقف حتى يُمنح. */
    public static function blocked(Contract $contract): bool
    {
        return $contract->step === 'ceo_sign' && (new Roster)->expected(PortalSystem::Management, 'ceo', 'granted')->isEmpty();
    }

    /**
     * @param  array<string, mixed>  $strokes
     */
    private static function record(Contract $contract, User $by, array $strokes, Request $request): void
    {
        $contract->signatures()->create(self::signer($contract) + [
            'party' => self::party($contract), 'user_id' => $by->id, 'strokes' => $strokes,
            'ip_address' => $request->ip(), 'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
            'document_hash' => Document::hash($contract->shared()->document), 'signed_at' => now(),
        ]);
    }

    /** توقيع العميل أولًا، ومعه يأخذ العقد رقمه. */
    private static function first(Contract $contract, User $by): void
    {
        $contract->update(['number' => self::number()]);
        Flow::log($contract, 'client_signed', $by, ['role' => 'signatory']);
        Flow::enter($contract, 'ceo_sign');
    }

    /** توقيع الشركة يُتم العقد: الملف الموقّع، وملفات المشروع، وحالته. ويعيد مسار الملف ليُحذف إن تعذّر الحفظ. */
    private static function complete(Contract $contract, User $by, ContractVersion $version, ?string &$path): void
    {
        $project = $contract->project;
        $document = Document::dated($version->document, $contract->number, Values::date(now(), $version->document['locale']));
        $pdf = app(ContractFiles::class)->signed($contract, $document);
        // إعادة المعاملة تكتب ملفًا جديدًا، فلا يبقى ملف المحاولة السابقة.
        $path === null || Storage::disk('local')->delete($path);
        $path = 'contracts/'.$contract->id.'/'.Str::random(40);
        throw_unless(Storage::disk('local')->put($path, $pdf), RuntimeException::class, 'File write failed.');

        $contract->update(['effective_at' => now(), 'signed_path' => $path, 'signed_hash' => hash('sha256', $pdf)]);
        $project->files()->create([
            'category' => 'contract', 'uploaded_by' => $by->id, 'original_name' => ContractFiles::signedName($contract),
            'path' => $path, 'size' => strlen($pdf),
        ]);
        Flow::log($contract, 'company_signed', $by, ['role' => 'ceo']);
        Flow::enter($contract, 'done');

        if (Project::whereKey($project->id)->where('status', 'awaiting_contract')->update(['status' => 'contract_signed']) === 1) {
            $project->events()->create(['user_id' => $by->id, 'type' => 'contract_signed']);
        }
    }

    /** أرقام السنة متصلة: WI-C-2027-0001. يُستدعى والمعاملة قائمة، والمفتاح الفريد يمنع التكرار. */
    private static function number(): string
    {
        $prefix = 'WI-C-'.now('Asia/Riyadh')->year.'-';
        $last = Contract::where('number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('number')->value('number');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 4, '0', STR_PAD_LEFT);
    }
}
