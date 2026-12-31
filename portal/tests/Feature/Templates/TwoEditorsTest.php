<?php

namespace Tests\Feature\Templates;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Enums\PortalSystem;
use App\Models\MessageDraft;
use App\Models\User;
use App\Support\Templates\Catalog;
use App\Support\Templates\Drafts;
use App\Support\Templates\EditorView;
use App\Support\Templates\MessageCheck;
use App\Support\Templates\MessageRef;
use App\Support\Templates\Preview;
use App\Support\Templates\Publisher;
use App\Support\Templates\PublishRefused;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** مديران يعدلان الرسالة نفسها: ما نشره أحدهما لا يضيع بنشر الآخر، وما لا يصح في القالب العام وأسماء البيانات. */
class TwoEditorsTest extends TemplateTestCase
{
    private const KEY = 'contract.ceo_approval';

    private User $first;

    private User $second;

    private MessageRef $ref;

    protected function setUp(): void
    {
        parent::setUp();
        $this->first = $this->admin();
        $this->second = $this->staff('admin2@wesalinnovation.sa', PortalSystem::Admin, 'system_admin');
        $this->ref = new MessageRef(MessageChannel::Mail, self::KEY, MessageVariant::ArabicMale);
    }

    /**
     * ما ترسله الصفحة: كل الحقول كما عرضتها، وفوقها ما كُتب.
     *
     * @param  array<string, mixed>  $typed
     * @param  array<string, mixed>  $view
     */
    private function save(User $user, array $view, array $typed): void
    {
        Drafts::save($user, $this->ref, $typed + array_map(fn (array $field): mixed => $field['value'], $view['fields']), $view['version']);
    }

    private function publish(User $user): ?string
    {
        try {
            Publisher::publish($user, MessageChannel::Mail, self::KEY);
        } catch (PublishRefused $refused) {
            return $refused->getMessage();
        }

        return null;
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function pages(): array
    {
        return ['the page stays open' => [false], 'the page is opened again' => [true]];
    }

    #[DataProvider('pages')]
    public function test_publishing_an_older_draft_keeps_the_fields_its_owner_never_touched(bool $isOpenedAgain): void
    {
        $page = EditorView::of($this->first, $this->ref);
        $this->save($this->first, $page, ['subject' => 'عقد {اسم المشروع} أ']);
        $this->save($this->second, $page, ['action' => 'زر من ب', 'lines' => 'نص من ب {اسم المشروع}']);
        $this->assertNull($this->publish($this->second));

        $page = $isOpenedAgain ? EditorView::of($this->first, $this->ref) : $page;
        $this->save($this->first, $page, ['subject' => 'عقد {اسم المشروع} أ.']);
        // الحفظ بعد فتح الصفحة لا يُخفي التنبيه ولا يتجاوز الرسالة.
        $this->assertTrue(EditorView::of($this->first, $this->ref)['stale']);
        $this->assertSame(['subject'], array_column(Drafts::pending($this->first, MessageChannel::Mail), 'field'));
        $this->assertSame(__('message_templates.errors.conflict'), $this->publish($this->first));
        $this->assertFalse(EditorView::of($this->first, $this->ref)['stale']);

        $this->assertNull($this->publish($this->first));
        $this->assertEquals(['subject' => 'عقد {project} أ.', 'action' => 'زر من ب', 'lines' => 'نص من ب {project}'], Drafts::published($this->ref)->content);
    }

    public function test_a_field_both_changed_shows_the_published_text_and_waits_for_a_decision(): void
    {
        Drafts::save($this->first, $this->ref, ['action' => 'زر أ'], 0);
        Drafts::save($this->second, $this->ref, ['action' => 'زر ب'], 0);
        $this->publish($this->second);
        $field = EditorView::of($this->first, $this->ref)['fields']['action'];

        $this->assertSame(['زر أ', 'زر ب', true], [$field['value'], $field['published'], $field['isDraft']]);
        $this->assertNotNull($this->publish($this->first));
        $this->assertSame('زر ب', Drafts::published($this->ref)->content['action']);
    }

    public function test_a_field_returned_to_its_original_in_a_draft_returns_alone(): void
    {
        Drafts::save($this->first, $this->ref, ['action' => 'زر', 'subject' => 'عقد {اسم المشروع}'], 0);
        $this->publish($this->first);
        Drafts::save($this->first, $this->ref, ['action' => null], 1);

        $this->assertSame(['action' => null], Drafts::of($this->first, $this->ref)->content);
        $this->assertSame(Catalog::original($this->ref)['action'], EditorView::of($this->first, $this->ref)['fields']['action']['value']);
        $this->publish($this->first);
        $this->assertSame(['subject' => 'عقد {project}'], Drafts::published($this->ref)->content);
    }

    public function test_a_draft_that_matches_what_was_published_waits_for_nothing(): void
    {
        Drafts::save($this->first, $this->ref, ['action' => 'زر'], 0);
        Drafts::save($this->second, $this->ref, ['action' => 'زر'], 0);
        $this->publish($this->second);

        $this->assertSame([], Drafts::pending($this->first, MessageChannel::Mail));
        $this->assertSame('edited', EditorView::of($this->first, $this->ref)['variants']['ar-m']);
        $this->assertSame(0, Publisher::publish($this->first, MessageChannel::Mail));
        $this->assertSame(1, Drafts::published($this->ref)->version);
    }

    /**
     * @return array<string, array{string, string, ?string}>
     */
    public static function generalTexts(): array
    {
        return [
            'name in a greeting' => ['evening', 'مساء الخير {الاسم}', null], 'year in the rights' => ['rights', 'حقوق {السنة}', null],
            'year in a greeting' => ['morning', 'أهلًا {السنة}', 'misplaced'], 'name in the signer' => ['signer', 'فريق {الاسم}', 'misplaced'],
            'year in the sender' => ['sender', 'وصال {السنة}', 'misplaced'], 'unknown in the sender' => ['sender', 'وصال {شيء}', 'unknown'],
        ];
    }

    #[DataProvider('generalTexts')]
    public function test_each_general_field_takes_only_the_variable_it_fills(string $field, string $text, ?string $error): void
    {
        $ref = new MessageRef(MessageChannel::Mail, Catalog::GENERAL, MessageVariant::ArabicMale);
        $names = array_flip(Catalog::variables($ref));
        $text = strtr($text, ['{الاسم}' => '{'.array_search('name', $names, true).'}', '{السنة}' => '{'.array_search('year', $names, true).'}']);
        Drafts::save($this->first, $ref, [$field => $text], 0);
        $said = MessageCheck::errors($ref, Drafts::of($this->first, $ref)->content)[$field] ?? null;

        $error === null ? $this->assertNull($said) : $this->assertStringEndsWith(preg_split('/\{:name}/', __('message_templates.errors.'.$error))[1], (string) $said);
    }

    public function test_the_name_of_a_detail_takes_no_variable_or_mark(): void
    {
        foreach (['جهة {project}', 'جهة *مهمة*', 'جهة }'] as $label) {
            $this->assertSame(['facts' => __('message_templates.errors.plain')], MessageCheck::errors($this->ref, ['facts' => [['key' => 'value', 'label' => $label]]]));
        }
    }

    public function test_reading_stays_the_same_size_however_many_drafts_wait(): void
    {
        $count = function (callable $work): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $work();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        Drafts::save($this->first, $this->ref, ['action' => 'زر'], 0);
        $one = $count(fn () => Drafts::pending($this->first, MessageChannel::Mail));

        foreach (Catalog::keys(MessageChannel::Mail) as $template) {
            Drafts::save($this->first, new MessageRef(MessageChannel::Mail, $template, MessageVariant::ArabicMale), ['note' => 'ملاحظة'], 0);
        }

        $this->assertSame(count(Catalog::keys(MessageChannel::Mail)), MessageDraft::count());
        $this->assertSame($one, $count(fn () => Drafts::pending($this->first, MessageChannel::Mail)));
        // مسودة القالب والقالب العام وخياراتهما، والمنشور مرة واحدة.
        $this->assertLessThan(20, $count(fn () => Preview::mail($this->first, $this->ref)));
    }
}
