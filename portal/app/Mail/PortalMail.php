<?php

namespace App\Mail;

use App\Enums\MessageChannel;
use App\Models\User;
use App\Support\Greeting;
use App\Support\Roles\RoleTitles;
use App\Support\Templates\MessageScope;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Headers;

/** القالب الموحد لرسائل البوابة: الشعار، ثم السلام والمخاطبة، ثم المتن. */
abstract class PortalMail extends Mailable
{
    public ?User $recipient = null;

    public function greet(User $user): static
    {
        $this->recipient = $user;

        return $this;
    }

    /**
     * @return array<string, mixed> العنوان والأسطر، وما يلزم من رمز وبيانات وزر. لكل بيان اسمه وقيمته ومفتاحه في قالب الرسالة.
     */
    abstract protected function body(): array;

    /** مفتاحها في config/message_templates.php. ما لا مفتاح له يبقى على نصه الأصلي ولا يتوقف إرساله. */
    public function template(): ?string
    {
        return null;
    }

    /** قالب إشعارها، إن اختلف عن قالب بريدها. */
    public function noticeTemplate(): ?string
    {
        return $this->template();
    }

    /**
     * ما يجوز ذكره في نصها المعدّل غير بيانات الصندوق.
     *
     * @return array<string, string|int|null>
     */
    protected function words(): array
    {
        return [];
    }

    /**
     * مدير المشروع ومالكه، ليُكتب لقب كل منهما بصيغته.
     *
     * @return array{?User, ?User}
     */
    protected function holders(): array
    {
        return [null, null];
    }

    /**
     * @return array<string, string|int|null> قيمة كل متغير في قالبها
     */
    final public function values(): array
    {
        return $this->words() + array_column($this->body()['facts'] ?? [], 1, 2);
    }

    final public function fitted(string $text): string
    {
        return RoleTitles::fit($text, ...$this->holders());
    }

    /**
     * @param  mixed  $mailer
     * @return mixed
     */
    public function send($mailer)
    {
        return MessageScope::run($this, MessageChannel::Mail, function () use ($mailer) {
            // لغة الرسالة لا لغة الصفحة: اسم المرسل من نسختها.
            $sender = $this->withLocale($this->locale, fn (): string => MessageScope::current()->sender());
            $sender === config('mail.from.name') || $this->from(config('mail.from.address'), $sender);

            return parent::send($mailer);
        });
    }

    /**
     * @return string
     */
    public function render()
    {
        return MessageScope::run($this, MessageChannel::Mail, fn () => parent::render());
    }

    /**
     * ما يظهر منها في مركز الإشعارات، بلغة الصفحة الحالية. رسائل الدخول والحساب لا تظهر فيه،
     * ولا يُحفظ مع الإشعار رابط تفعيل.
     *
     * @return array{kind: 'project'|'contract'|'meeting'|'duty', project: ?int, title: string, place: ?string, action: string, path: string, once: ?string}|null
     */
    public function notice(): ?array
    {
        return null;
    }

    /** رسالة آلية: لا ترد عليها أنظمة الرد التلقائي. */
    public function headers(): Headers
    {
        return new Headers(text: ['Auto-Submitted' => 'auto-generated']);
    }

    /** هل تصل نسخة منها إلى متابع الرسائل؟ الرمز ورابط الحساب لصاحبهما وحده. */
    public function copied(): bool
    {
        return true;
    }

    /** الرسمية لكل حساب خارجي: العميل ومقدم الخدمة. رسائل الحساب (الرمز والاستعادة) ليست رسمية لأحد. */
    protected function isFormal(): bool
    {
        return $this->recipient !== null && ! $this->recipient->isStaff();
    }

    public function content(): Content
    {
        return MessageScope::run($this, MessageChannel::Mail, $this->page(...));
    }

    private function page(): Content
    {
        $scope = MessageScope::current();
        $formal = $this->isFormal() || (bool) $this->recipient?->honorific?->isAlwaysFormal();
        $greeting = $this->recipient === null
            ? null
            : ($formal ? Greeting::formal($this->recipient) : Greeting::daily($this->recipient));

        $look = $this->recipient?->gender?->look() ?? 'x';
        $body = $scope->shape($this->body());
        // ما ليس له قيمة بلغة الرسالة لا يظهر سطره.
        $facts = array_values(array_filter($body['facts'] ?? [], fn (array $fact): bool => filled($fact[1])));

        return new Content(view: 'mail.message', text: 'mail.message-text', with: ['facts' => $facts] + $body + [
            'salam' => __('portal.mail.salam'),
            'greeting' => $greeting,
            'look' => $look,
            'press' => __('portal.mail.press.'.$look),
            'linkHint' => __('portal.mail.link_hint'),
            'links' => $scope->links(),
            // للشكر الأصلي صورة بخط الهوية، وما عُدّل يُكتب.
            'signImage' => $scope->general('signoff') === null,
            'signoff' => __('portal.mail.signoff.'.$look),
            'signer' => __('portal.mail.signer'),
            // السنة من يوم الإرسال بتوقيت الرياض.
            'rights' => __('portal.mail.rights', ['year' => now('Asia/Riyadh')->year]),
            'lines' => [], 'after' => [], 'points' => null, 'code' => null, 'window' => null, 'actionUrl' => null,
            'actionLabel' => null, 'note' => null, 'secondUrl' => null, 'secondLabel' => null, 'footer' => null,
        ]);
    }
}
