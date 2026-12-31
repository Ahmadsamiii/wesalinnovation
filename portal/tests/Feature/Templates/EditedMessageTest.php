<?php

namespace Tests\Feature\Templates;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Mail\ContractMail;
use App\Mail\ManagerNoticeMail;
use App\Models\Contract;
use App\Models\MessageText;
use App\Models\Notice;
use App\Support\Templates\Catalog;
use App\Support\Templates\MessageRef;
use App\Support\Templates\Overrides;
use App\Support\Templates\Preview;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;

/** ما يصل إلى المستلم بعد نشر تعديل على القالب. */
class EditedMessageTest extends TemplateTestCase
{
    private const APPROVAL = 'contract.ceo_approval';

    private Contract $contract;

    protected function setUp(): void
    {
        parent::setUp();
        $this->contract = $this->reach('ceo_approval');
        $this->realMail();
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function live(string $template, MessageVariant $variant, array $content, MessageChannel $channel = MessageChannel::Mail): void
    {
        MessageText::updateOrCreate((new MessageRef($channel, $template, $variant))->toArray(), ['content' => $content, 'version' => 1]);
        Overrides::forget();
    }

    private function approval(string $locale = 'ar', string $look = 'm'): Email
    {
        $user = $this->reader($this->ceo, $look);

        return $this->deliver((new ContractMail($this->contract, 'ceo_approval', 'https://example.sa/contract'))->greet($user), $locale, $user);
    }

    /**
     * @return array<string, array{string, string, ?string}>
     */
    public static function readers(): array
    {
        return [
            'arabic male' => ['ar', 'm', 'ar-m'], 'arabic female' => ['ar', 'f', 'ar-f'], 'arabic unknown' => ['ar', 'x', 'ar-m'],
            'english male' => ['en', 'm', 'en-m'], 'english female' => ['en', 'f', 'en-f'], 'english unknown' => ['en', 'x', 'en-m'],
        ];
    }

    #[DataProvider('readers')]
    public function test_each_reader_gets_the_version_of_their_language_and_form(string $locale, string $look, string $variant): void
    {
        foreach (MessageVariant::texts() as $case) {
            $this->live(self::APPROVAL, $case, ['subject' => 'Version '.$case->value]);
        }

        $this->assertSame('Version '.$variant, $this->approval($locale, $look)->getSubject());
    }

    public function test_an_unknown_form_keeps_the_neutral_original_when_only_the_feminine_is_edited(): void
    {
        $original = $this->approval('ar', 'x')->getHtmlBody();
        $this->live(self::APPROVAL, MessageVariant::ArabicFemale, ['subject' => 'نص للمؤنث', 'lines' => 'نص للمؤنث']);

        $this->assertSame($original, $this->approval('ar', 'x')->getHtmlBody());
    }

    public function test_lines_are_added_removed_and_reordered(): void
    {
        $this->live('contract.draft', MessageVariant::ArabicMale, ['lines' => "السطر الثاني\nالسطر الأول\nسطر جديد عن {project}"]);
        $mail = $this->deliver((new ContractMail($this->contract, 'draft', 'https://example.sa/contract'))->greet($this->reader($this->owner, 'm')), 'ar');

        $this->assertMatchesRegularExpression('/السطر الثاني.*السطر الأول.*سطر جديد عن '.$this->project->mailName().'/su', $mail->getHtmlBody());
        $this->live('contract.draft', MessageVariant::ArabicMale, ['lines' => 'سطر واحد']);
        $body = $this->deliver((new ContractMail($this->contract, 'draft', 'https://example.sa/contract'))->greet($this->reader($this->owner, 'm')), 'ar')->getTextBody();
        $this->assertStringContainsString("سطر واحد\n", $body);
        $this->assertStringNotContainsString(strip_tags(strtr(__('contract_mail.lines.draft.2'), [':project' => $this->project->mailName()])), $body);
    }

    public function test_facts_are_renamed_hidden_reordered_and_added(): void
    {
        $this->live(self::APPROVAL, MessageVariant::ArabicMale, ['facts' => [['key' => 'manager_phone', 'label' => 'للتواصل'], ['key' => 'version', 'label' => 'النسخة']]]);
        $body = $this->approval()->getTextBody();

        $this->assertStringContainsString('للتواصل: '.$this->project->manager_phone, $body);
        $this->assertGreaterThan(strpos($body, 'للتواصل'), strpos($body, 'النسخة: 1'));
        $this->assertStringNotContainsString(__('contract_mail.fact.value').':', $body);
    }

    public function test_button_and_note_are_edited(): void
    {
        $this->live(self::APPROVAL, MessageVariant::EnglishMale, ['action' => 'Open now', 'note' => 'Reply is not needed.']);
        $body = $this->approval('en')->getHtmlBody();

        $this->assertStringContainsString('>Open now</a>', $body);
        $this->assertStringContainsString('Reply is not needed.', $body);
    }

    public function test_starred_words_are_bold_in_the_body_and_plain_in_the_subject(): void
    {
        $this->live(self::APPROVAL, MessageVariant::EnglishMale, ['subject' => 'The *draft* of {project}', 'lines' => 'Open the *draft of {project}* today, 2 * 3.']);
        $mail = $this->approval('en');

        $this->assertStringContainsString('<strong style="font-weight:700">draft of '.$this->project->name_en.'</strong> today, 2 * 3.', $mail->getHtmlBody());
        $this->assertStringContainsString('Open the draft of '.$this->project->name_en.' today', $mail->getTextBody());
        $this->assertStringStartsWith('The draft of ', $mail->getSubject());
    }

    public function test_markup_in_an_edited_text_or_a_value_is_escaped(): void
    {
        $this->project->update(['name_en' => 'A <img src=x> *B*']);
        $this->contract->refresh();
        $this->live(self::APPROVAL, MessageVariant::EnglishMale, [
            'lines' => '<script>alert(1)</script> {project}', 'action' => '<i>Go</i>', 'note' => '<a href="//x">x</a>', 'facts' => [['key' => 'project', 'label' => '<u>Project</u>']],
        ]);
        $body = $this->approval('en')->getHtmlBody();

        foreach (['<script', '<img src=x', '<i>Go', '<a href="//x"', '<u>'] as $markup) {
            $this->assertStringNotContainsString($markup, $body);
        }

        // ما كتبه العميل في اسم مشروعه لا يصير تنسيقًا.
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; A &lt;img src=x&gt; *B*', $body);
    }

    public function test_the_riyal_sign_is_drawn_in_the_body_and_written_in_the_subject(): void
    {
        $this->live(self::APPROVAL, MessageVariant::ArabicMale, ['subject' => 'عقد بقيمة {value}', 'lines' => 'القيمة {value}']);
        $mail = $this->approval();

        $this->assertStringContainsString('ريال سعودي', $mail->getSubject());
        $this->assertMatchesRegularExpression('/القيمة [^<]*<img src="[^"]*riyal/u', $mail->getHtmlBody());
        $this->assertStringNotContainsString("\u{20C1}", $mail->getSubject().$mail->getHtmlBody().$mail->getTextBody());
    }

    public function test_a_variable_without_a_value_leaves_no_gap(): void
    {
        $this->contract->update(['request_note' => null]);
        $this->live(self::APPROVAL, MessageVariant::ArabicMale, ['subject' => 'اعتماد {as} المسودة {unknown}']);

        $this->assertSame('اعتماد المسودة', trim($this->deliver((new ContractMail($this->contract, 'ceo_approval', 'https://example.sa'))->greet($this->reader($this->pm, 'm')), 'ar')->getSubject()));
    }

    public function test_role_titles_follow_the_holder_in_an_edited_text(): void
    {
        $this->pm->update(['gender' => 'female']);
        $this->contract->refresh();
        $this->live(self::APPROVAL, MessageVariant::ArabicMale, ['lines' => 'راجعها مدير المشروع.']);

        $this->assertStringContainsString('مديرة المشروع', $this->approval()->getTextBody());
    }

    public function test_the_notice_is_edited_apart_from_its_mail(): void
    {
        $this->live(self::APPROVAL, MessageVariant::ArabicMale, ['title' => 'مسودة {project} جاهزة', 'place' => '{entity}', 'action' => 'فتح'], MessageChannel::Notice);
        $subject = $this->approval()->getSubject();
        $notice = Notice::latest('id')->first();

        $this->assertSame('مسودة '.$this->project->mailName().' جاهزة', $notice->title);
        $this->assertSame([$this->project->client->name, 'فتح'], [$notice->place, $notice->action]);
        $this->assertNotSame($notice->title, $subject);
        $this->assertStringNotContainsString('جاهزة', $notice->title_en);
    }

    public function test_the_general_template_shapes_every_mail(): void
    {
        $this->live(Catalog::GENERAL, MessageVariant::EnglishMale, [
            'salam' => false, 'evening' => 'Hi {name}!', 'morning' => 'Hello {name}!', 'honorific' => false, 'press' => 'Tap below', 'link_hint' => 'Or copy:',
            'signoff' => 'With thanks,', 'signer' => 'Wesal', 'rights' => 'Rights {year}', 'sender' => 'Wesal team',
        ]);
        $this->live(Catalog::GENERAL, MessageVariant::All, ['link_x' => '', 'link_mail' => 'mailto:hello@example.sa', 'copy' => ['team@example.sa']]);
        $this->ceo->update(['honorific' => 'dr']);
        $mail = $this->approval('en');

        $this->assertStringContainsString('Hello Sample!', $mail->getHtmlBody());
        $this->assertStringContainsString('With thanks,</p>', $mail->getHtmlBody());
        $this->assertStringContainsString("Wesal\n\nRights 2027", $mail->getTextBody());
        $this->assertStringContainsString('hello@example.sa', $mail->getTextBody());

        foreach (['Peace be upon you', 'salam-en', 'signoff-en', 'x.com'] as $gone) {
            $this->assertStringNotContainsString($gone, $mail->getHtmlBody());
        }

        $this->assertSame(['Wesal team', 'portal@example.sa'], [$mail->getFrom()[0]->getName(), $mail->getFrom()[0]->getAddress()]);
        $this->assertSame('team@example.sa', $mail->getCc()[0]->getAddress());
    }

    /** ما كتبه العميل في اسم مشروعه أو جهته يصل كما كتبه، ولو كان فيه لقب أو رمز متغير. */
    public function test_a_name_with_a_title_in_it_is_not_changed_by_an_edit(): void
    {
        $this->project->update(['name' => 'دليل مدير المشروع :entity']);
        $this->pm->update(['gender' => 'female']);
        $this->contract->refresh();
        $before = $this->approval();
        $ref = new MessageRef(MessageChannel::Mail, self::APPROVAL, MessageVariant::ArabicMale);
        $this->live(self::APPROVAL, MessageVariant::ArabicMale, ['subject' => 'عن {project}', 'lines' => '{project} عند مدير المشروع'] + Catalog::original($ref));
        $after = $this->approval();

        $this->assertStringContainsString('دليل مدير المشروع :entity', $before->getHtmlBody());
        $this->assertSame('عن '.$this->project->mailName(), $after->getSubject());
        $this->assertStringContainsString($this->project->mailName().' عند مديرة المشروع', $after->getTextBody());
    }

    public function test_the_sender_of_an_english_mail_has_no_arabic_name(): void
    {
        config(['mail.from.name' => 'شركة تجريبية']);
        $sender = fn (string $locale): string => $this->approval($locale)->getFrom()[0]->getName();
        $english = __('portal.mail.signer', [], 'en');

        $this->assertSame(['شركة تجريبية', $english], [$sender('ar'), $sender('en')]);
        $this->assertSame($english, Preview::mail($this->ceo, new MessageRef(MessageChannel::Mail, self::APPROVAL, MessageVariant::EnglishFemale))['sender']);
        $this->assertSame($english, Catalog::original(new MessageRef(MessageChannel::Mail, Catalog::GENERAL, MessageVariant::EnglishMale))['sender']);

        $this->live(Catalog::GENERAL, MessageVariant::EnglishMale, ['sender' => 'The *Wesal* team']);
        $this->assertSame('The Wesal team', $sender('en'));
    }

    public function test_an_edit_does_not_leak_into_the_pages(): void
    {
        $this->live('approval.approved', MessageVariant::ArabicMale, ['action' => 'زر آخر']);
        $mail = (new ManagerNoticeMail($this->project->approvals()->sole(), 'approved'))->greet($this->reader($this->pm, 'm'));
        $before = __('projects.notice.action');

        $this->assertStringContainsString('زر آخر', $this->deliver($mail, 'ar')->getTextBody());
        $this->assertSame($before, __('projects.notice.action'));
        $this->assertNotSame('زر آخر', $before);
    }

    public function test_a_missing_table_falls_back_to_the_original_text_and_is_logged_once(): void
    {
        $original = $this->approval()->getHtmlBody();
        Schema::drop('message_texts');
        Schema::drop('message_switches');
        Overrides::forget();
        Log::spy();

        $this->assertSame($original, $this->approval()->getHtmlBody());
        Log::shouldHaveReceived('warning')->once()->with('Message templates unavailable', \Mockery::type('array'));
    }

    public function test_every_template_has_a_preview_with_sample_details_only(): void
    {
        foreach ([...Catalog::keys(MessageChannel::Mail), Catalog::GENERAL] as $template) {
            foreach (MessageVariant::texts() as $variant) {
                $seen = Preview::mail($this->ceo, new MessageRef(MessageChannel::Mail, $template, $variant));
                $this->assertDoesNotMatchRegularExpression('/\{[^}]*\}/u', $seen['subject'].$seen['text'], $template);
                $this->assertStringNotContainsString('message_templates.', $seen['text']);
                $this->assertStringNotContainsString($this->project->text('name'), $seen['html']);

                if ($variant->locale() === 'en') {
                    $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $seen['subject'].$seen['text'], $template);
                }
            }
        }

        foreach ([MessageChannel::Notice, MessageChannel::Sms, MessageChannel::Whatsapp] as $channel) {
            foreach (Catalog::keys($channel) as $template) {
                $ref = new MessageRef($channel, $template, MessageVariant::EnglishFemale);
                $seen = implode(' ', array_filter($channel === MessageChannel::Notice ? Preview::notice($this->ceo, $ref) : Preview::short($this->ceo, $ref)));
                $this->assertDoesNotMatchRegularExpression('/[{}]|\p{Arabic}|:[a-z]/u', $seen, $template);
            }
        }
    }
}
