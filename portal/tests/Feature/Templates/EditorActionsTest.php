<?php

namespace Tests\Feature\Templates;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Http\Middleware\SecurityHeaders;
use App\Mail\PortalMail;
use App\Models\MessageChange;
use App\Models\MessageText;
use App\Models\User;
use App\Support\Templates\Drafts;
use App\Support\Templates\EditorPage;
use App\Support\Templates\MessageRef;
use App\Support\Templates\Publisher;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use ReflectionClassConstant;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/** المعاينة في إطارها، ورسالة التجربة، وسجل التعديلات. */
class EditorActionsTest extends TemplateTestCase
{
    private const KEY = 'contract.ceo_approval';

    private User $admin;

    private MessageRef $ref;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->admin();
        $this->ref = new MessageRef(MessageChannel::Mail, self::KEY, MessageVariant::ArabicMale);
    }

    private function publish(string $subject, string $template = self::KEY): MessageChange
    {
        $ref = new MessageRef(MessageChannel::Mail, $template, MessageVariant::ArabicMale);
        Drafts::save($this->admin, $ref, ['subject' => $subject], Drafts::published($ref)?->version ?? 0);
        Publisher::publish($this->admin, MessageChannel::Mail, $template);

        return MessageChange::latest('id')->firstOrFail();
    }

    public function test_the_preview_alone_may_be_framed_and_runs_nothing(): void
    {
        Drafts::save($this->admin, $this->ref, ['lines' => 'سطر من المسودة <script>alert(1)</script>'], 0);
        $reply = $this->on($this->admin)->get(route('templates.preview', $this->ref->toArray()))->assertOk()->assertSee('سطر من المسودة')->assertDontSee('<script', false);
        $policy = $reply->headers->get('Content-Security-Policy');

        foreach (["default-src 'none'", "frame-ancestors 'self'", "form-action 'none'", 'sandbox allow-same-origin'] as $rule) {
            $this->assertStringContainsString($rule, $policy);
        }

        $this->assertStringNotContainsString('script', $policy);
        $this->assertSame('SAMEORIGIN', $reply->headers->get('X-Frame-Options'));

        $page = $this->on($this->admin)->get(route('templates.show', $this->ref->toArray()));
        $this->assertSame('DENY', $page->headers->get('X-Frame-Options'));
        $this->assertStringContainsString("frame-ancestors 'none'", $page->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('unsafe', $page->headers->get('Content-Security-Policy'));
        $this->assertSame('DENY', $this->on($this->owner)->get(route('templates.preview', $this->ref->toArray()))->assertNotFound()->headers->get('X-Frame-Options'));
    }

    /** الخادم يكتب الترويسات نفسها بعد البوابة، فلولا الاستثناء نفسه لمُنع الإطار بعد النشر. */
    public function test_the_server_file_frees_the_same_preview(): void
    {
        $file = file_get_contents(public_path('.htaccess'));
        $policy = (new ReflectionClassConstant(SecurityHeaders::class, 'PREVIEW'))->getValue();

        $this->assertStringContainsString('Content-Security-Policy "'.$policy.'" env=PORTAL_PREVIEW', $file);
        $this->assertStringContainsString('X-Frame-Options "SAMEORIGIN" env=PORTAL_PREVIEW', $file);
        $this->assertSame(1, preg_match('/THE_REQUEST} (\S+)\s+RewriteRule \^ - \[E=PORTAL_PREVIEW:1]/', $file, $rule));
        $line = fn (string $url): string => 'GET '.parse_url($url, PHP_URL_PATH).' HTTP/1.1';

        foreach (MessageVariant::texts() as $variant) {
            $this->assertMatchesRegularExpression('#'.$rule[1].'#', $line(route('templates.preview', $this->ref->with($variant)->toArray())));
        }

        $this->assertDoesNotMatchRegularExpression('#'.$rule[1].'#', $line(route('templates.show', $this->ref->toArray())));
        $this->assertMatchesRegularExpression('#'.$rule[1].'#', $line(route('templates.preview', ['mail', 'contract.r_activate_1', 'ar-m'])));
        $this->assertDoesNotMatchRegularExpression('#'.$rule[1].'#', 'GET /login?'.parse_url(route('templates.preview', $this->ref->toArray()), PHP_URL_PATH).' HTTP/1.1');
        $this->assertDoesNotMatchRegularExpression('#'.$rule[1].'#', 'GET /login?next=/admin/templates/mail/edit/x HTTP/1.1');
    }

    public function test_the_test_reaches_the_admin_alone(): void
    {
        $this->realMail();
        $url = route('templates.test', $this->ref->toArray());
        $this->on($this->admin)->post($url, ['fields' => ['subject' => 'عقد {اسم المشروع} للتجربة'], 'options' => ['cc' => 'team@example.sa', 'bcc' => 'hidden@example.sa'], 'to' => 'other@example.sa'])
            ->assertRedirect(route('templates.show', $this->ref->toArray()))->assertSessionHas('notice', __('template_editor.test.sent', [], 'ar'));

        $mail = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame([$this->admin->inbox()], array_map(fn ($address): string => $address->getAddress(), $mail->getTo()));
        $this->assertSame([[], []], [$mail->getCc(), $mail->getBcc()]);
        $this->assertStringStartsWith('تجربة: عقد', $mail->getSubject());
        $this->assertSame(0, MessageText::count());
    }

    public function test_the_test_is_limited(): void
    {
        $this->realMail();
        $url = route('templates.test', $this->ref->toArray());

        foreach (range(1, 5) as $_) {
            $this->on($this->admin)->post($url)->assertRedirect();
        }

        $this->on($this->admin)->post($url)->assertTooManyRequests();
    }

    public function test_a_failed_test_says_so_and_keeps_the_address_out_of_the_log(): void
    {
        $this->realMail();
        config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'broken']]);
        Mail::extend('broken', fn (): AbstractTransport => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('550 '.$message->getEnvelope()->getRecipients()[0]->getAddress());
            }

            public function __toString(): string
            {
                return 'broken';
            }
        });
        Log::spy();
        $this->on($this->admin)->post(route('templates.test', $this->ref->toArray()))->assertRedirect()->assertSessionHas('error', __('template_editor.test.failed', [], 'ar'));
        Log::shouldHaveReceived('warning')->withArgs(fn (string $text, array $with): bool => ! str_contains(json_encode($with), '@'));
    }

    public function test_the_history_shows_and_filters_every_change(): void
    {
        $this->publish('عنوان أول');
        $this->publish('عنوان آخر {اسم المشروع}', 'approval.second');
        $url = route('templates.history', 'mail');

        $this->on($this->admin)->get($url)->assertOk()->assertSee('عنوان أول')->assertSee('عنوان آخر')->assertSee(__('template_editor.history.before', [], 'ar'));
        $this->on($this->admin)->get($url.'?template='.self::KEY)->assertSee('عنوان أول')->assertDontSee('عنوان آخر');
        $this->on($this->admin)->get($url.'?by='.$this->admin->id)->assertSee('عنوان أول');
        $this->on($this->admin)->get($url.'?template=nothing&by=999')->assertOk()->assertSee('عنوان آخر');
        $this->on($this->admin)->get($url.'?template[]=x&by[]=1')->assertOk()->assertSee('عنوان آخر');
        $this->on($this->admin)->get(route('templates.history', 'sms'))->assertOk()->assertSee(__('template_editor.history.none', [], 'ar'));
    }

    public function test_the_text_before_a_change_returns(): void
    {
        $this->publish('أول');
        $second = $this->publish('ثانٍ');
        $url = route('templates.version.restore', $second);

        $this->on($this->admin)->post($url, ['only' => '1'])->assertRedirect(route('templates.history', ['mail', 'template' => self::KEY]))->assertSessionHas('notice', __('template_editor.history.reverted', [], 'ar'));
        $this->assertSame('أول', MessageText::sole()->content['subject']);
        $this->on($this->admin)->post($url)->assertRedirect(route('templates.history', 'mail'))->assertSessionHas('notice', __('template_editor.history.same', [], 'ar'));
        $this->on($this->admin)->post('/admin/templates/history/999999/restore')->assertNotFound();
    }

    public function test_the_length_of_a_text_message_is_counted_as_providers_count_it(): void
    {
        $size = EditorPage::size(...);
        $this->assertSame([[70, 1], [71, 2], [160, 1], [161, 2]], [$size(str_repeat('ن', 70)), $size(str_repeat('ن', 71)), $size(str_repeat('n', 160)), $size(str_repeat('n', 161))]);
    }

    /** أصناف البريد لا تتغير بالتجربة: لا يخرج إلا بريد واحد مبني من المعاينة. */
    public function test_the_portal_mailables_are_not_sent_by_a_test(): void
    {
        $this->on($this->admin)->post(route('templates.test', $this->ref->toArray()))->assertRedirect();
        Mail::assertNotSent(PortalMail::class);
    }
}
