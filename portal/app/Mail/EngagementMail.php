<?php

namespace App\Mail;

use App\Enums\UserStatus;
use App\Models\Engagement;
use App\Models\Project;
use App\Support\Engagements\EngagementFacts;
use App\Support\Engagements\EngagementFiles;
use App\Support\Readable;
use App\Support\Roles\RoleTitles;
use App\Support\Templates\MessageScope;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Log;
use Throwable;

/** رسالة خطوة من خطوات عقد الخدمات. نصها في lang/engagement_mail بمفتاحها، وبياناتها من EngagementFacts. */
class EngagementMail extends PortalMail
{
    /** رسالة النسخة الموقّعة: فيها ملف العقد، فلا تخرج نسخة منها لغير صاحبها. */
    private const COPY = 'copy';

    /** أحداث قد تُعاد رسالتها، وإشعارها واحد. */
    private const ONCE = ['late', 'ending', 'ending_person'];

    /** رسائل يختلف نصها في عقد التنفيذ وحده، فلا يُذكر فيها إطلاق ولا دعم. */
    private const DELIVERY = ['signed', 'ending'];

    /**
     * @param  string|null  $activation  رابط تفعيل لمن لم يفعّل حسابه بعد
     */
    public function __construct(
        public readonly Engagement $engagement,
        public readonly string $key,
        public readonly string $url,
        public readonly ?string $activation = null,
    ) {}

    /** كل رسالة تفتح صفحة العقد: يُقرأ فيها كاملًا، ومنها يُوقَّع أو يُعاد بملاحظة. */
    public static function page(Engagement $engagement, bool $absolute = true): string
    {
        return route('engagements.show', $engagement->id, $absolute);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->lines()[0]);
    }

    public function copied(): bool
    {
        return $this->activation === null && $this->key !== self::COPY;
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        // تعذّر الملف لا يمنع وصول الرسالة: النسخة نفسها في الحساب.
        try {
            $file = $this->key === self::COPY ? app(EngagementFiles::class)->copy($this->engagement) : null;
        } catch (Throwable $error) {
            Log::warning('Engagement attachment failed', ['engagement' => $this->engagement->id, 'error' => $error::class]);
            $file = null;
        }

        return $file === null ? [] : [Attachment::fromData(fn () => $file['pdf'], $file['name'])->withMime('application/pdf')];
    }

    /** من لم يفعّل حسابه لا يُكتب له إشعار بعد: عقده يظهر في صفحته الرئيسية حين يدخل. */
    public function notice(): ?array
    {
        return $this->recipient?->status === UserStatus::Invited ? null : [
            'kind' => 'contract',
            // إشعارات المشروع تُحذف ممن لا يفتحه، ومقدم الخدمة لا يفتحه قبل بداية عقده ولا بعد نهايته.
            'project' => $this->recipient?->isStaff() ? $this->engagement->project_id : null,
            'title' => $this->lines()[0], 'place' => EngagementFacts::place($this->engagement, $this->recipient),
            'action' => __('engagement_mail.action.'.$this->key), 'path' => self::page($this->engagement, false), 'once' => $this->once(),
        ];
    }

    /**
     * العنوان أولًا، ثم المتن. لا يُعاد العنوان في المتن.
     *
     * @return non-empty-list<string>
     */
    private function lines(): array
    {
        $words = [':project' => $this->engagement->project->mailName(), ':ends_on' => (string) EngagementFacts::day($this->engagement->ends_on),
            ':read_days' => (string) config('engagements.read_days')];
        $lines = __('engagement_mail.lines.'.$this->wording());

        return array_map(fn (string $line, int $place): string => MessageScope::isWritten('engagement_mail.lines.'.$this->wording().'.'.$place)
            ? $line : Project::tidy(strtr(RoleTitles::fit($line, $this->engagement->project->manager), $words)), $lines, array_keys($lines));
    }

    /** مفتاح نصها في ملف اللغة: لعقد التنفيذ وحده نص آخر في بعضها. */
    private function wording(): string
    {
        return $this->key.(! $this->engagement->hasSupport() && in_array($this->key, self::DELIVERY, true) ? '_delivery' : '');
    }

    /** مفتاحها في config/message_templates.php. */
    public function template(): string
    {
        return 'engagement.'.$this->wording();
    }

    protected function words(): array
    {
        $project = $this->engagement->project;

        return [
            'project' => $project->mailName(), 'provider' => $this->engagement->displayName(), 'manager' => Readable::text($project->text('manager_name')),
            'manager_phone' => $project->manager_phone, 'ends_on' => EngagementFacts::day($this->engagement->ends_on), 'read_days' => config('engagements.read_days'),
        ];
    }

    protected function holders(): array
    {
        return [$this->engagement->project->manager, null];
    }

    protected function body(): array
    {
        $lines = $this->lines();
        // حساب لم يُفعّل ولا عقد ينتظره لا يفتح شيئًا، فلا زر في رسالته.
        $opens = $this->activation !== null || $this->recipient?->status !== UserStatus::Invited;

        return [
            'title' => $lines[0],
            'lines' => array_slice($lines, 1),
            'facts' => EngagementFacts::mail($this->engagement, $this->key, $this->recipient),
            'actionUrl' => $opens ? $this->activation ?? $this->url : null,
            'actionLabel' => __('engagement_mail.action.'.($this->activation === null ? $this->key : 'activate')),
            'note' => $this->activation === null ? null : __('projects.mail.link_life', ['hours' => config('portal.invite_hours')]),
        ];
    }

    private function once(): ?string
    {
        $engagement = $this->engagement;

        return ! in_array($this->key, self::ONCE, true) ? null : implode('-', [
            'eng', $this->key, $engagement->id, $this->key === 'late' ? $engagement->step_since?->timestamp : $engagement->ends_on?->format('Ymd').'-'.$engagement->reminders_sent,
        ]);
    }
}
