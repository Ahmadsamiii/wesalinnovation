<?php

namespace App\Mail;

use App\Models\Contract;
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

    protected function body(): array
    {
        return [
            'title' => $this->say('subject'),
            'lines' => [$this->say('line'), $this->say('life')],
            'code' => $this->code,
            'footer' => $this->say('ignore'),
        ];
    }

    private function say(string $key): string
    {
        return __('contract_mail.code.'.$key, [
            'project' => $this->contract->project->displayName(), 'minutes' => config('portal.code_minutes'),
        ]);
    }
}
