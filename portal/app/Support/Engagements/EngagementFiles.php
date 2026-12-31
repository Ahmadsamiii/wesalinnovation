<?php

namespace App\Support\Engagements;

use App\Models\Engagement;
use App\Models\EngagementSignature;
use App\Models\User;
use App\Support\Contracts\Values;
use App\Support\Pdf\ContractPdf;
use App\Support\Pdf\UnsupportedText;
use App\Support\Verification\Mark;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/** ملفات عقد الخدمات: مسودة بعلامة مائية، ونسخة موقّعة محفوظة، والإثبات النظامي. ولا تصل إلى العميل. */
class EngagementFiles
{
    /** ملف العقد كما يراه هذا المستخدم الآن، أو لا شيء إن لم يكن له ما يقرؤه. */
    public function for(Engagement $engagement, User $user): ?array
    {
        $version = EngagementAccess::readable($user, $engagement);

        return match (true) {
            // المسودة عند مدير المشروع تُقرأ من حقولها، فيظهر فيها آخر ما حُفظ.
            $engagement->step === 'draft' && EngagementAccess::isInternal(EngagementAccess::capacities($user, $engagement)) => $this->preview($engagement),
            $engagement->isDone() && $version !== null => $this->copy($engagement),
            $version !== null => ['name' => self::draftName($version->number, $version->document['locale']), 'pdf' => $this->draft($engagement, $version->document)],
            default => null,
        };
    }

    /**
     * معاينة ما في النموذج المحفوظ قبل إرساله.
     *
     * @return array{name: string, pdf: string}
     */
    public function preview(Engagement $engagement): array
    {
        $next = (int) $engagement->versions()->max('number') + 1;

        return ['name' => self::draftName($next, $engagement->locale), 'pdf' => $this->draft($engagement, EngagementDocument::of($engagement))];
    }

    /**
     * النسخة الموقّعة كما حُفظت. ملف تغيّر عن بصمته لا يُسلَّم لأحد.
     *
     * @return array{name: string, pdf: string}|null
     */
    public function copy(Engagement $engagement): ?array
    {
        $pdf = $engagement->signed_path === null ? null : Storage::disk('local')->get($engagement->signed_path);

        if ($pdf === null || ! hash_equals((string) $engagement->signed_hash, hash('sha256', $pdf))) {
            Log::error('Signed engagement file is missing or changed', ['engagement' => $engagement->id]);

            return null;
        }

        return ['name' => __('engagements.server.text.signed_file', ['number' => $engagement->number], $engagement->locale), 'pdf' => $pdf];
    }

    /**
     * الإثبات النظامي، لمن يعمل للشركة في هذا العقد وحده.
     *
     * @return array{name: string, path: string, type: string}|null
     */
    public function proof(Engagement $engagement): ?array
    {
        $disk = Storage::disk('local');

        return $engagement->proof_path === null || ! $disk->exists($engagement->proof_path) ? null
            : ['name' => (string) $engagement->proof_name, 'path' => $engagement->proof_path, 'type' => $disk->mimeType($engagement->proof_path) ?: 'application/octet-stream'];
    }

    /**
     * النسخة الموقّعة برقمها وتاريخها وتوقيعي الطرفين وختم الشركة.
     *
     * @param  array<string, mixed>  $document
     */
    public function signed(Engagement $engagement, array $document): string
    {
        $signatures = $engagement->signatures()->where('engagement_version_id', $engagement->current_version_id)->get()
            ->mapWithKeys(fn (EngagementSignature $signature): array => [$signature->party => [
                'entity' => $signature->entity, 'name' => $signature->name, 'title' => $signature->title,
                'date' => Values::date($signature->signed_at, $document['locale']), 'strokes' => $signature->strokes,
            ]])->all();
        $seal = config('contracts.seal');
        $sealed = is_string($seal) && is_file($seal);
        $sealed || Log::warning('Contract seal is missing', ['engagement' => $engagement->id]);

        return $this->render($document, [
            'number' => $document['number'], 'date' => $document['date'], 'seal' => $sealed ? $seal : null,
            'mark' => Mark::of($engagement, $document['locale'], $document['number']),
            'signatures' => ['company' => $signatures['company'], 'client' => $signatures['person'] + self::card($engagement)],
        ]);
    }

    /**
     * مسودة بعلامة مائية. ولا يظهر فيها رسم توقيع، ولو وقّعت الشركة على نسختها.
     *
     * @param  array<string, mixed>  $document
     */
    private function draft(Engagement $engagement, array $document): string
    {
        return $this->render(EngagementDocument::draft($document), [
            'watermark' => __('contracts.server.text.draft', [], $document['locale']),
            'mark' => Mark::of($engagement, $document['locale']),
            'signatures' => ['client' => EngagementSigning::person($engagement) + self::card($engagement)],
        ]);
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $options
     */
    private function render(array $document, array $options): string
    {
        try {
            return ContractPdf::make($document, $options);
        } catch (UnsupportedText $error) {
            throw new EngagementRefused('characters', ['characters' => implode(' ', array_slice($error->characters, 0, 10))]);
        }
    }

    /**
     * بطاقة الفرد بلا صفة ولا ختم.
     *
     * @return array{individual: bool}
     */
    private static function card(Engagement $engagement): array
    {
        return ['individual' => $engagement->isPerson()];
    }

    private static function draftName(int $number, string $locale): string
    {
        return __('engagements.server.text.draft_file', ['number' => $number], $locale);
    }
}
