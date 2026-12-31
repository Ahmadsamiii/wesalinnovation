<?php

namespace App\Mail;

use App\Models\Contract;
use App\Models\Project;
use Illuminate\Mail\Mailables\Envelope;

/** رمز التوقيع: يسمّي العقد، ويقول إن إدخاله توقيع، فلا يُظن رمز دخول. */
class SignCodeMail extends LoginCodeMail
{
    public function __construct(string $code, public readonly Contract $contract)
    {
        parent::__construct($code);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->say('subject'));
    }

    public function template(): string
    {
        return 'contract.sign_code';
    }

    protected function words(): array
    {
        return ['project' => $this->contract->project->mailName(), 'minutes' => config('portal.code_minutes')];
    }

    protected function holders(): array
    {
        return [$this->contract->project->manager, null];
    }

    protected function body(): array
    {
        return [
            'title' => $this->say('subject'),
            'lines' => [$this->say('line')],
            'code' => $this->code,
            'footer' => $this->say('ignore'),
        ];
    }

    private function say(string $key): string
    {
        return Project::tidy(__('contract_mail.code.'.$key, $this->words()));
    }
}
