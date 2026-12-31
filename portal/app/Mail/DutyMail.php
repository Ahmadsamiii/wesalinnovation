<?php

namespace App\Mail;

use App\Models\DutyOccurrence;
use App\Support\Contracts\ContractFacts;
use App\Support\Duties\DutyText;
use App\Support\Projects\WorkingDays;
use App\Support\Templates\MessageScope;
use Illuminate\Mail\Mailables\Envelope;

/**
 * تذكير بموعد التزام نظامي: قبله، أو في آخر يوم، أو بعد أن تأخر. نصه في lang/duty_mail بمفتاحه.
 * before وlast وlate لمسؤول الالتزام، وlate_ceo للمدير التنفيذي خبرًا بالتأخر.
 */
class DutyMail extends PortalMail
{
    /**
     * @param  string  $key  before أو last أو late أو late_ceo
     * @param  string  $stage  مرحلة التذكير: d30 أو d7 أو d1 أو late. لكل موعد رسالة واحدة في كل مرحلة
     */
    public function __construct(public readonly DutyOccurrence $occurrence, public readonly string $key, public readonly string $stage) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->lines()[0]);
    }

    public function template(): string
    {
        return 'duty.'.$this->key;
    }

    /** @return array<string, string|int|null> */
    protected function words(): array
    {
        $rule = $this->occurrence->rule;

        return [
            'duty' => $this->occurrence->title(), 'left' => $this->left(), 'due' => $this->due(),
            'authority' => $rule->text('authority'), 'duty_owner' => $rule->owner->label(),
        ];
    }

    /** @return array{kind: 'duty', project: null, title: string, place: string, action: string, path: string, once: string} */
    public function notice(): array
    {
        return [
            'kind' => 'duty', 'project' => null, 'title' => rtrim($this->lines()[0], '.'), 'place' => $this->occurrence->rule->text('authority'),
            'action' => __('duty_mail.action'), 'path' => route('duties.show', $this->occurrence->id, false), 'once' => 'duty-'.$this->occurrence->id.'-'.$this->stage,
        ];
    }

    protected function body(): array
    {
        $lines = $this->lines();
        $words = $this->words();

        return [
            'title' => $lines[0],
            'lines' => array_slice($lines, 1),
            'facts' => [
                [__('duty_mail.fact.authority'), $words['authority'], 'authority'],
                [__('duty_mail.fact.due'), $words['due'], 'due'],
                [__('duty_mail.fact.owner'), $words['duty_owner'], 'duty_owner'],
            ],
            'actionUrl' => route('duties.show', $this->occurrence->id),
            'actionLabel' => __('duty_mail.action'),
            'footer' => __('duty_mail.review'),
        ];
    }

    /**
     * العنوان أولًا، ثم المتن.
     *
     * @return non-empty-list<string>
     */
    private function lines(): array
    {
        $words = [':duty' => (string) $this->words()['duty'], ':left' => $this->left(), ':due' => $this->due(), ':duty_owner' => $this->occurrence->rule->owner->label()];
        $lines = __('duty_mail.lines.'.$this->key);

        // النص المكتوب من «قوالب الرسائل» بياناته مملوءة، فلا يُعالج كنص ملف اللغة.
        return array_map(fn (string $line, int $place): string => MessageScope::isWritten('duty_mail.lines.'.$this->key.'.'.$place) ? $line : strtr($line, $words), $lines, array_keys($lines));
    }

    private function left(): string
    {
        return DutyText::left($this->occurrence->daysLeft(WorkingDays::today()) ?? 0);
    }

    private function due(): string
    {
        return $this->occurrence->due_on === null ? '' : ContractFacts::date($this->occurrence->due_on);
    }
}
