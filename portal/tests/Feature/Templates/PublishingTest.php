<?php

namespace Tests\Feature\Templates;

use App\Enums\AuditAction;
use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Models\AuditLog;
use App\Models\MessageChange;
use App\Models\MessageDraft;
use App\Models\MessageText;
use App\Models\User;
use App\Support\Templates\Catalog;
use App\Support\Templates\Drafts;
use App\Support\Templates\EditorView;
use App\Support\Templates\History;
use App\Support\Templates\MessageCheck;
use App\Support\Templates\MessageRef;
use App\Support\Templates\Preview;
use App\Support\Templates\Publisher;
use App\Support\Templates\PublishRefused;
use PHPUnit\Framework\Attributes\DataProvider;

/** دورة التعديل: مسودة، ثم نشر، ثم سجل يُستعاد منه. */
class PublishingTest extends TemplateTestCase
{
    private User $admin;

    private MessageRef $ref;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->admin();
        $this->ref = new MessageRef(MessageChannel::Mail, 'contract.ceo_approval', MessageVariant::ArabicMale);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function publish(array $input, ?User $by = null, ?MessageRef $ref = null): void
    {
        $by ??= $this->admin;
        $ref ??= $this->ref;
        Drafts::save($by, $ref, $input, Drafts::published($ref)?->version ?? 0);
        Publisher::publish($by, $ref->channel, $ref->template);
    }

    private function refused(callable $work): PublishRefused
    {
        try {
            $work();
        } catch (PublishRefused $refused) {
            return $refused;
        }

        $this->fail('Nothing was refused.');
    }

    public function test_a_draft_changes_nothing_until_it_is_published(): void
    {
        Drafts::save($this->admin, $this->ref, ['subject' => 'مسودة {اسم المشروع}'], 0);

        $this->assertSame(['subject' => 'مسودة {project}'], Drafts::of($this->admin, $this->ref)->content);
        $this->assertSame(0, MessageText::count());
        $this->assertStringStartsWith('مسودة منصة', Preview::mail($this->admin, $this->ref)['subject']);
        $this->assertStringStartsNotWith('مسودة منصة', Preview::mail($this->owner, $this->ref)['subject']);

        $this->assertSame(1, Publisher::publish($this->admin, MessageChannel::Mail));
        $this->assertSame([['subject' => 'مسودة {project}'], 1], [MessageText::sole()->content, MessageText::sole()->version]);
        $this->assertSame(0, MessageDraft::count());
    }

    public function test_a_draft_keeps_only_what_differs_from_the_original(): void
    {
        $fields = EditorView::of($this->admin, $this->ref)['fields'];
        $this->assertNull(Drafts::save($this->admin, $this->ref, array_map(fn (array $field): mixed => $field['value'], $fields), 0));

        Drafts::save($this->admin, $this->ref, ['subject' => 'أول', 'action' => 'ثانٍ'], 0);
        Drafts::save($this->admin, $this->ref, ['subject' => null], 0);
        $this->assertSame(['action' => 'ثانٍ'], Drafts::of($this->admin, $this->ref)->content);
        $this->assertNull(Drafts::save($this->admin, $this->ref, ['action' => $fields['action']['original']], 0));
        $this->assertSame(0, MessageDraft::count());
    }

    public function test_the_editor_shows_variables_by_their_names_in_each_language(): void
    {
        $this->assertStringContainsString('{اسم المشروع}', EditorView::of($this->admin, $this->ref)['fields']['subject']['value']);
        $english = $this->ref->with(MessageVariant::EnglishMale);
        $this->assertStringContainsString('{project name}', EditorView::of($this->admin, $english)['fields']['subject']['value']);
        Drafts::save($this->admin, $english, ['subject' => 'About {Project  Name}'], 0);
        $this->assertSame('About {project}', Drafts::of($this->admin, $english)->content['subject']);
    }

    public function test_publishing_over_a_newer_version_is_refused_once_with_a_message(): void
    {
        $other = $this->staff('second@wesalinnovation.sa');
        Drafts::save($this->admin, $this->ref, ['subject' => 'نص الأول {اسم المشروع}'], 0);
        $this->publish(['subject' => 'نص الثاني {اسم المشروع}'], $other);

        $this->assertTrue(EditorView::of($this->admin, $this->ref)['stale']);
        $refused = $this->refused(fn () => Publisher::publish($this->admin, MessageChannel::Mail));
        $this->assertSame(__('message_templates.errors.conflict'), $refused->getMessage());
        $this->assertSame('نص الثاني {project}', MessageText::sole()->content['subject']);
        $this->assertSame('نص الأول {project}', Drafts::of($this->admin, $this->ref)->content['subject']);

        // رأى المنشور مع الرسالة، فنشره بعدها عن علم.
        Publisher::publish($this->admin, MessageChannel::Mail);
        $this->assertSame(['نص الأول {project}', 2], [MessageText::sole()->content['subject'], MessageText::sole()->version]);
    }

    public function test_a_page_opened_before_someone_published_does_not_overwrite_them(): void
    {
        $this->publish(['subject' => 'نص الثاني {اسم المشروع}'], $this->staff('second@wesalinnovation.sa'));
        Drafts::save($this->admin, $this->ref, ['subject' => 'نص الأول {اسم المشروع}'], 0);

        $this->refused(fn () => Publisher::publish($this->admin, MessageChannel::Mail));
        $this->assertSame('نص الثاني {project}', MessageText::sole()->content['subject']);
    }

    public function test_one_wrong_draft_blocks_the_whole_publish(): void
    {
        Drafts::save($this->admin, $this->ref, ['subject' => 'عقد {اسم المشروع}'], 0);
        Drafts::save($this->admin, $this->ref->with(MessageVariant::EnglishMale), ['subject' => 'Draft {draft numbr}'], 0);
        $refused = $this->refused(fn () => Publisher::publish($this->admin, MessageChannel::Mail));

        $this->assertStringContainsString('{draft numbr}', $refused->problems[0]['errors']['subject']);
        $this->assertSame([0, 2], [MessageText::count(), MessageDraft::count()]);
        $this->assertSame([null, $refused->problems[0]['errors']['subject']], array_column(Drafts::pending($this->admin, MessageChannel::Mail), 'error'));
    }

    /**
     * @return array<string, array{string, string, mixed, string}>
     */
    public static function mistakes(): array
    {
        return [
            'unknown variable' => ['ar-m', 'lines', 'رقم {رقم المسوده} {اسم المشروع}', 'unknown'], 'open brace' => ['ar-m', 'lines', 'عن {اسم المشروع} ثم {', 'braces'],
            'missing variable' => ['en-m', 'subject', 'A draft', 'missing'], 'empty subject' => ['ar-m', 'subject', '', 'required'],
            'line break in the subject' => ['ar-m', 'subject', "{اسم المشروع}\nBcc: x@example.sa", 'one_line'], 'long subject' => ['ar-m', 'subject', str_repeat('ا', 151), 'long'],
            'too many lines' => ['ar-m', 'lines', '{اسم المشروع}'.str_repeat("\nسطر", 12), 'many_lines'], 'html' => ['ar-m', 'lines', '{اسم المشروع} <b>مهم</b>', 'html'],
            'arabic in english' => ['en-f', 'action', 'Open الآن', 'arabic'], 'arabic label in english' => ['en-f', 'facts', [['key' => 'value', 'label' => 'القيمة']], 'arabic'],
            'unknown fact' => ['ar-m', 'facts', [['key' => 'password', 'label' => 'كلمة المرور']], 'fact'], 'fact without a name' => ['ar-m', 'facts', [['key' => 'value', 'label' => ' ']], 'required'],
            'repeated fact' => ['ar-m', 'facts', [['key' => 'value', 'label' => 'أ'], ['key' => 'value', 'label' => 'ب']], 'fact_twice'],
            'wrong copy address' => ['all', 'cc', 'a@example.sa, wrong', 'emails'], 'too many copies' => ['all', 'bcc', 'a@e.sa b@e.sa c@e.sa d@e.sa e@e.sa f@e.sa', 'emails'],
        ];
    }

    #[DataProvider('mistakes')]
    public function test_a_mistake_is_named_beside_its_field(string $variant, string $field, mixed $value, string $error): void
    {
        $ref = $this->ref->with(MessageVariant::from($variant));
        $input = [$field => $value] + ($field === 'subject' ? ['lines' => 'نص'] : []);
        Drafts::save($this->admin, $ref, $variant === 'en-m' ? [$field => $value, 'lines' => 'Text'] : $input, 0);
        $errors = MessageCheck::errors($ref, Drafts::of($this->admin, $ref)->content);
        $start = preg_split('/:\w+/', __('message_templates.errors.'.$error))[0];

        $this->assertStringStartsWith($start, $errors[$field === 'subject' && $error === 'missing' ? array_key_first($errors) : $field]);
    }

    public function test_general_links_are_checked_and_stored_as_links(): void
    {
        $ref = new MessageRef(MessageChannel::Mail, Catalog::GENERAL);
        $fields = EditorView::of($this->admin, $ref)['fields'];
        $this->assertStringNotContainsString('tel:', $fields['link_phone']['value']);
        Drafts::save($this->admin, $ref, ['link_phone' => '+966 50 000 0000', 'link_whatsapp' => '٩٦٦٥٠٠٠٠٠٠٠٠', 'link_web' => 'example.sa/a', 'link_mail' => 'Hello@example.sa', 'link_x' => ''], 0);
        $content = Drafts::of($this->admin, $ref)->content;

        $this->assertSame([], MessageCheck::errors($ref, $content));
        $this->assertEqualsCanonicalizing(['tel:+966500000000', 'https://wa.me/966500000000', 'https://example.sa/a', 'mailto:hello@example.sa', ''], array_values($content));

        Drafts::save($this->admin, $ref, ['link_phone' => '0500', 'link_web' => 'javascript:alert(1)', 'link_mail' => 'x', 'link_x' => 'a b'], 0);
        $this->assertEqualsCanonicalizing(['link_phone', 'link_web', 'link_mail', 'link_x'], array_keys(MessageCheck::errors($ref, Drafts::of($this->admin, $ref)->content)));
    }

    public function test_a_change_is_copied_to_the_other_form_only(): void
    {
        $female = $this->ref->with(MessageVariant::ArabicFemale);
        Drafts::save($this->admin, $female, ['action' => 'زر المؤنث'], 0);
        Drafts::save($this->admin, $this->ref, ['subject' => 'عقد {اسم المشروع}'], 0);
        Drafts::copy($this->admin, $this->ref);

        $this->assertEquals(['subject' => 'عقد {project}', 'action' => 'زر المؤنث'], Drafts::of($this->admin, $female)->content);
        $this->assertNull(Drafts::of($this->admin, $this->ref->with(MessageVariant::EnglishMale)));
    }

    public function test_discarding_removes_only_ones_own_drafts(): void
    {
        $other = $this->staff('second@wesalinnovation.sa');
        Drafts::save($this->admin, $this->ref, ['action' => 'أ'], 0);
        Drafts::save($other, $this->ref, ['action' => 'ب'], 0);

        $this->assertSame(1, Drafts::discard($this->admin, MessageChannel::Mail));
        $this->assertSame($other->id, MessageDraft::sole()->user_id);
    }

    public function test_restoring_the_original_keeps_copies_and_other_channels(): void
    {
        $all = $this->ref->with(MessageVariant::All);
        $notice = new MessageRef(MessageChannel::Notice, 'contract.ceo_approval', MessageVariant::ArabicMale);
        $this->publish(['action' => 'زر']);
        $this->publish(['cc' => 'copy@example.sa'], ref: $all);
        $this->publish(['action' => 'زر'], ref: $notice);
        Drafts::save($this->admin, $this->ref, ['action' => 'مسودة'], 1);

        $this->assertSame(1, Publisher::restore($this->admin, MessageChannel::Mail));
        $this->assertSame([null, 2], [Drafts::published($this->ref)->content, Drafts::published($this->ref)->version]);
        $this->assertSame(['cc' => ['copy@example.sa']], Drafts::published($all)->content);
        $this->assertSame(['action' => 'زر'], Drafts::published($notice)->content);
        $this->assertSame(0, MessageDraft::count());
    }

    public function test_history_shows_each_change_and_brings_back_the_text_before_it(): void
    {
        $this->publish(['action' => 'الأول']);
        $this->publish(['action' => 'الثاني']);
        $page = History::page(MessageChannel::Mail, 'contract.ceo_approval');

        $this->assertSame([['label' => 'نص الزر', 'before' => 'الأول', 'after' => 'الثاني']], $page->items()[0]['fields']);
        $this->assertSame([$this->admin->id => $this->admin->displayName()], History::people(MessageChannel::Mail));
        $this->assertTrue(Publisher::revert($this->admin, $page->items()[0]['change']));
        $this->assertSame(['الأول', 3], [Drafts::published($this->ref)->content['action'], Drafts::published($this->ref)->version]);
        $this->assertFalse(Publisher::revert($this->admin, $page->items()[0]['change']));
        $this->assertSame(['publish', 'publish', 'revert'], MessageChange::orderBy('id')->pluck('action')->all());
    }

    public function test_the_audit_log_names_the_template_without_its_text(): void
    {
        $this->publish(['action' => 'نص خاص']);
        $this->publish(['cc' => 'private@example.sa'], ref: $this->ref->with(MessageVariant::All));
        Publisher::restore($this->admin, MessageChannel::Mail);
        $logs = AuditLog::whereIn('action', [AuditAction::MessagesPublished, AuditAction::MessagesRestored])->orderBy('id')->get();

        $this->assertSame(['channel' => 'mail', 'template' => 'contract.ceo_approval', 'variants' => ['ar-m']], $logs[0]->meta);
        $this->assertSame([$this->admin->id, 3], [$logs[2]->user_id, $logs->count()]);
        $this->assertDoesNotMatchRegularExpression('/private@|نص خاص/u', json_encode($logs->pluck('meta'), JSON_UNESCAPED_UNICODE));
    }

    public function test_the_list_shows_the_state_of_each_template(): void
    {
        $this->publish(['action' => 'زر'], ref: new MessageRef(MessageChannel::Mail, 'contract.draft', MessageVariant::ArabicMale));
        Drafts::save($this->admin, $this->ref, ['action' => 'أ'], 0);
        $rows = array_column(EditorView::rows($this->admin, MessageChannel::Mail), 'state', 'key');

        $this->assertSame(['draft', 'edited', null], [$rows['contract.ceo_approval'], $rows['contract.draft'], $rows['contract.sign']]);
        $this->assertSame('draft', EditorView::of($this->admin, $this->ref)['variants']['ar-m']);
    }

    public function test_short_messages_are_prepared_without_being_sent(): void
    {
        foreach ([MessageChannel::Sms, MessageChannel::Whatsapp] as $channel) {
            $ref = new MessageRef($channel, 'account.code', MessageVariant::ArabicMale);
            $this->assertStringContainsString('{الرمز}', EditorView::of($this->admin, $ref)['fields']['text']['value']);
            Drafts::save($this->admin, $ref, ['text' => 'بلا رمز'], 0);
            $this->assertArrayHasKey('text', MessageCheck::errors($ref, Drafts::of($this->admin, $ref)->content));
            Drafts::save($this->admin, $ref, ['text' => 'رمزك *{الرمز}*'], 0);
            $this->assertSame('رمزك *123456*', Preview::short($this->admin, $ref)['text']);
            $this->assertSame(1, Publisher::publish($this->admin, $channel));
        }
    }
}
