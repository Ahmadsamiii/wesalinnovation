<?php

namespace App\Mail;

use App\Models\User;
use App\Support\Greeting;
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
     * @return array<string, mixed> العنوان والأسطر، وما يلزم من رمز وبيانات وزر.
     */
    abstract protected function body(): array;

    /**
     * ما يظهر منها في مركز الإشعارات، بلغة الصفحة الحالية. رسائل الدخول والحساب لا تظهر فيه،
     * ولا يُحفظ مع الإشعار رابط تفعيل.
     *
     * @return array{kind: 'project'|'contract'|'meeting', project: ?int, title: string, place: ?string, action: string, path: string, once: ?string}|null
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
        $formal = $this->isFormal() || (bool) $this->recipient?->honorific?->isAlwaysFormal();
        $greeting = $this->recipient === null
            ? null
            : ($formal ? Greeting::formal($this->recipient) : Greeting::daily($this->recipient));

        $look = $this->recipient?->gender?->look() ?? 'x';
        $body = $this->body();
        // ما ليس له قيمة بلغة الرسالة لا يظهر سطره.
        $facts = array_values(array_filter($body['facts'] ?? [], fn (array $fact): bool => filled($fact[1])));

        return new Content(view: 'mail.message', text: 'mail.message-text', with: ['facts' => $facts] + $body + [
            'greeting' => $greeting,
            'look' => $look,
            'signoff' => __('portal.mail.signoff.'.$look),
            'signer' => __('portal.mail.signer'),
            // السنة من يوم الإرسال بتوقيت الرياض.
            'rights' => __('portal.mail.rights', ['year' => now('Asia/Riyadh')->year]),
            'lines' => [], 'after' => [], 'code' => null, 'window' => null, 'actionUrl' => null,
            'actionLabel' => null, 'note' => null, 'secondUrl' => null, 'secondLabel' => null, 'footer' => null,
        ]);
    }
}
