<?php

namespace App\Mail;

use App\Models\Engagement;
use App\Models\Project;
use Illuminate\Mail\Mailables\Envelope;

/** رمز توقيع عقد الخدمات: يقول إن إدخاله توقيع، فلا يُظن رمز دخول. */
class EngagementCodeMail extends LoginCodeMail
{
    public function __construct(string $code, public readonly Engagement $engagement)
    {
        parent::__construct($code);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->say('subject'));
    }

    public function template(): string
    {
        return 'engagement.sign_code';
    }

    protected function words(): array
    {
        return ['project' => $this->engagement->project->mailName(), 'minutes' => config('portal.code_minutes')];
    }

    protected function holders(): array
    {
        return [$this->engagement->project->manager, null];
    }

    protected function body(): array
    {
        return ['title' => $this->say('subject'), 'lines' => [$this->say('line')], 'code' => $this->code, 'footer' => $this->say('ignore')];
    }

    private function say(string $key): string
    {
        return Project::tidy(__('engagement_mail.code.'.$key, $this->words()));
    }
}
