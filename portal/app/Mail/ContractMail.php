<?php

namespace App\Mail;

use App\Models\Contract;
use App\Models\Project;
use App\Support\Contracts\ContractFacts;
use App\Support\Contracts\ContractFiles;
use App\Support\Roles\RoleTitles;
use App\Support\Templates\MessageScope;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** رسالة خطوة من خطوات العقد. نصها في lang/contract_mail بمفتاحها، وبياناتها من ContractFacts. */
class ContractMail extends PortalMail
{
    /** رسائل يُرفق معها ملف العقد. */
    private const DRAFT = ['draft', 'r_client_review'];

    /** رسائل تفتح صفحة التوقيع. */
    private const SIGN = ['sign', 'ceo_sign', 'r_client_sign', 'r_ceo_sign'];

    /**
     * @param  string|null  $activation  رابط تفعيل لمن لم يفعّل حسابه بعد
     */
    public function __construct(
        public readonly Contract $contract,
        public readonly string $key,
        public readonly string $url,
        public readonly ?string $activation = null,
    ) {}

    public static function page(Contract $contract, string $key, bool $absolute = true): string
    {
        // رابط اجتماع الانطلاق في البريد يطلب الدخول أولًا، ثم يفتح صفحة الموعد. وفي الإشعار يفتح صفحة العقد.
        if ($key === 'kickoff' && $absolute) {
            return route('projects.meeting', $contract->project_id);
        }

        // من نسخة الدعوة يفتح مدير المشروع صفحة مشروعه.
        if ($key === 'kickoff_sent_pm') {
            return route('projects.show', $contract->project_id, $absolute);
        }

        return route(in_array($key, self::SIGN, true) ? 'contract.sign' : 'contract.show', $contract->project_id, $absolute);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->lines()[0]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        // تعذّر الملف لا يمنع وصول الرسالة: النسخة نفسها في الحساب.
        try {
            return $this->file();
        } catch (Throwable $error) {
            Log::warning('Contract attachment failed', ['contract' => $this->contract->id, 'error' => $error::class]);

            return [];
        }
    }

    /**
     * العنوان أولًا، ثم المتن. لا يُعاد العنوان في المتن.
     *
     * @return non-empty-list<string>
     */
    protected function lines(): array
    {
        $words = [':project' => $this->contract->project->mailName()] + ContractFacts::signing($this->contract, $this->recipient);

        $lines = __('contract_mail.lines.'.$this->key);

        return array_map(fn (string $line, int $place): string => MessageScope::isWritten('contract_mail.lines.'.$this->key.'.'.$place)
            ? $line : Project::tidy(strtr(RoleTitles::fit($line, $this->contract->project->manager), $words)), $lines, array_keys($lines));
    }

    public function template(): string
    {
        return 'contract.'.$this->key;
    }

    protected function words(): array
    {
        [$project, $entity, $as] = array_values(ContractFacts::signing($this->contract, $this->recipient));

        return ['project' => $project, 'entity' => $entity, 'as' => trim($as), 'hours' => config('portal.invite_hours')] + ContractFacts::common($this->contract);
    }

    protected function holders(): array
    {
        return [$this->contract->project->manager, null];
    }

    public function copied(): bool
    {
        return $this->activation === null;
    }

    /** تذكير التفعيل لا يُحفظ إشعارًا: لا يُقرأ إلا بعد التفعيل. */
    public function notice(): ?array
    {
        return $this->isActivation() ? null : [
            'kind' => 'contract', 'project' => $this->contract->project_id, 'title' => $this->lines()[0],
            'place' => $this->contract->project->displayName(), 'action' => __('contract_mail.action.'.$this->key),
            'path' => self::page($this->contract, $this->key, false), 'once' => $this->once(),
        ];
    }

    private function isActivation(): bool
    {
        return str_starts_with($this->key, 'r_activate_');
    }

    /** خبر التأخر يُعاد حتى يصل بريده، وهو حدث واحد لكل خطوة. */
    private function once(): ?string
    {
        return $this->key === 'late' ? 'late-'.$this->contract->id.'-'.$this->contract->step.'-'.$this->contract->step_since?->timestamp : null;
    }

    protected function body(): array
    {
        $lines = $this->lines();

        return [
            'title' => $lines[0],
            'lines' => array_slice($lines, 1),
            'facts' => ContractFacts::of($this->contract, $this->key, $this->recipient),
            'points' => Lang::has('contract_mail.points.'.$this->key) ? __('contract_mail.points.'.$this->key) : null,
            'actionUrl' => $this->activation ?? $this->url,
            'actionLabel' => __($this->activation === null ? 'contract_mail.action.'.$this->key : 'contract_mail.action.activate'),
            'note' => $this->activation === null ? null : __('projects.mail.link_life', ['hours' => config('portal.invite_hours')]),
        ];
    }

    /**
     * @return list<Attachment>
     */
    private function file(): array
    {
        if ($this->key === 'signed' && $this->contract->signed_path !== null) {
            $pdf = Storage::disk('local')->get($this->contract->signed_path);

            return $pdf === null ? [] : [Attachment::fromData(fn () => $pdf, ContractFiles::signedName($this->contract))->withMime('application/pdf')];
        }

        $version = in_array($this->key, self::DRAFT, true) ? $this->contract->shared() : null;

        if ($version === null) {
            return [];
        }

        $pdf = app(ContractFiles::class)->draft($version);

        return [Attachment::fromData(fn () => $pdf, ContractFiles::draftName($version))->withMime('application/pdf')];
    }
}
