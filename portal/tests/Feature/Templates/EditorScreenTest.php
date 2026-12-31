<?php

namespace Tests\Feature\Templates;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Enums\PortalSystem;
use App\Http\Middleware\SetLocale;
use App\Models\MessageChange;
use App\Models\MessageDraft;
use App\Models\MessageText;
use App\Models\User;
use App\Support\Templates\Catalog;
use App\Support\Templates\Drafts;
use App\Support\Templates\MessageRef;
use App\Support\Templates\Publisher;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\DataProvider;

/** صفحة الرسالة الواحدة: ما يظهر فيها، والمسودة، والنشر، والاستعادة. */
class EditorScreenTest extends TemplateTestCase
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

    /**
     * @param  array<string, mixed>  $input
     */
    private function write(array $input, ?MessageRef $ref = null): void
    {
        $ref ??= $this->ref;
        Drafts::save($this->admin, $ref, $input, Drafts::published($ref)?->version ?? 0);
    }

    private function page(?MessageRef $ref = null): string
    {
        return route('templates.show', ($ref ?? $this->ref)->toArray());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function screens(): array
    {
        return [
            'mail' => ['mail', 'contract.ceo_approval'], 'locked mail' => ['mail', 'account.code'], 'notice' => ['notice', 'contract.ceo_approval'],
            'sms' => ['sms', 'account.code'], 'whatsapp' => ['whatsapp', 'project.deliverable'], 'general' => ['mail', Catalog::GENERAL],
        ];
    }

    #[DataProvider('screens')]
    public function test_every_version_opens_in_both_languages(string $channel, string $template): void
    {
        foreach (['ar', 'en'] as $locale) {
            $this->withUnencryptedCookie(SetLocale::COOKIE, $locale);

            foreach (MessageVariant::texts() as $variant) {
                $url = $template === Catalog::GENERAL ? route('templates.general', $variant) : route('templates.show', [$channel, $template, $variant]);
                $page = $this->on($this->admin)->get($url)->assertOk()->getContent();

                $this->assertSame(4, substr_count($page, 'href="'.str_replace('/'.$variant->value, '/', $url)), 'versions');
                $this->assertStringNotContainsString('template_editor.', $page);
                $this->assertStringNotContainsString('message_templates.', $page);
                $this->assertSame(0, preg_match('/<[^>]+\s(style|on[a-z]+)=/', $page, $inline), $inline[0] ?? '');
            }
        }
    }

    /** نمط العنوان في المسارات يتسع لكل مفتاح في الفهرس، وما يأتي بعده. */
    public function test_every_registered_message_has_a_page(): void
    {
        foreach (MessageChannel::cases() as $channel) {
            foreach (Catalog::keys($channel) as $template) {
                $this->on($this->admin)->get(route('templates.show', [$channel, $template]))->assertOk();
            }
        }

        $this->on($this->admin)->get(route('templates.preview', ['mail', 'contract.r_activate_3', 'en-f']))->assertOk();
    }

    public function test_the_english_page_of_an_english_version_has_no_arabic_letter(): void
    {
        $this->withUnencryptedCookie(SetLocale::COOKIE, 'en');

        foreach (self::screens() as [$channel, $template]) {
            $url = $template === Catalog::GENERAL ? route('templates.general', 'en-f') : route('templates.show', [$channel, $template, 'en-f']);
            $page = $this->on($this->admin)->get($url)->assertOk()->getContent();
            $main = strip_tags(substr($page, strpos($page, '<main'), strpos($page, '</main>') - strpos($page, '<main')));

            $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $main, $channel.' '.$template);
        }
    }

    public function test_the_page_opens_on_the_version_of_whoever_opens_it(): void
    {
        $this->admin->update(['gender' => 'female']);
        $this->withUnencryptedCookie(SetLocale::COOKIE, 'en');
        $this->on($this->admin)->get(route('templates.show', ['mail', self::KEY]))->assertOk()->assertSee(route('templates.draft', ['mail', self::KEY, 'en-f']));
        $this->on($this->admin)->get(route('templates.show', ['mail', Catalog::GENERAL]))->assertRedirect(route('templates.general'));
    }

    public function test_what_does_not_exist_is_not_found(): void
    {
        $paths = ['mail/edit/nothing', 'mail/edit/contract.ceo_approval/ar', 'mail/edit/contract.ceo_approval/all', 'fax/edit/contract.ceo_approval', 'sms/edit/contract.ceo_approval', 'notice/edit/general', 'notice/edit/contract.ceo_approval/ar-m/preview'];

        foreach ($paths as $path) {
            $this->on($this->admin)->get('/admin/templates/'.$path)->assertNotFound();
        }

        foreach (['mail/edit/nothing/ar-m/draft', 'mail/edit/contract.ceo_approval/all/draft', 'notice/edit/contract.ceo_approval/ar-m/test', 'mail/publish/nothing', 'mail/discard/nothing', 'mail/restore/nothing'] as $path) {
            $this->on($this->admin)->post('/admin/templates/'.$path)->assertNotFound();
        }
    }

    public function test_only_a_system_admin_reaches_any_of_it(): void
    {
        $this->write(['subject' => 'مسودة']);
        Publisher::publish($this->admin, MessageChannel::Mail);
        $change = MessageChange::firstOrFail();
        $key = $this->ref->toArray();
        $posts = [route('templates.draft', $key), route('templates.test', $key), route('templates.publish', ['mail', self::KEY]), route('templates.discard', ['mail', self::KEY]), route('templates.restore', ['mail', self::KEY]), route('templates.version.restore', $change)];

        foreach ([$this->owner, $this->pm, $this->ceo] as $user) {
            foreach ([$this->page(), route('templates.general'), route('templates.preview', $key), route('templates.history', 'mail')] as $url) {
                $this->on($user)->get($url)->assertNotFound();
            }

            foreach ($posts as $url) {
                $this->on($user)->post($url, ['fields' => ['subject' => 'لا']])->assertNotFound();
            }
        }

        $this->assertSame(['مسودة', 0], [MessageText::sole()->content['subject'], MessageDraft::count()]);
    }

    public function test_the_automatic_save_returns_the_changed_parts(): void
    {
        $reply = $this->on($this->admin)->postJson(route('templates.draft', $this->ref->toArray()), ['fields' => ['subject' => 'عقد {اسم المشروع} بانتظارك'], 'seen' => ['fields' => 0, 'options' => 0]])->assertOk();
        $html = $reply->json('html');

        $this->assertSame(['subject' => 'عقد {project} بانتظارك'], Drafts::of($this->admin, $this->ref)->content);
        $this->assertStringContainsString('id="ask-publish"', $html);
        $this->assertStringContainsString('data-part="foot-subject" data-look="changed"', $html);
        $this->assertStringNotContainsString('name="fields[subject]"', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function test_an_emptied_field_is_a_problem_and_a_restored_one_is_not(): void
    {
        $send = fn (array $input) => $this->on($this->admin)->postJson(route('templates.draft', $this->ref->toArray()), $input)->assertOk()->json('html');

        $this->assertStringContainsString('data-part="foot-subject" data-look="wrong"', $send(['fields' => ['subject' => '']]));
        $this->assertStringNotContainsString('id="ask-publish"', $send(['fields' => ['subject' => '']]));
        $this->assertStringContainsString('data-part="foot-subject" data-look=""', $send(['fields' => ['subject' => ''], 'reset' => 'subject']));
        $this->assertSame(0, MessageDraft::count());
    }

    public function test_an_unknown_variable_is_refused_before_publishing(): void
    {
        $this->write(['subject' => 'عقد {متغير غريب}']);
        $this->on($this->admin)->get($this->page())->assertOk()->assertSee('data-look="wrong"', false)->assertDontSee('id="ask-publish"', false);
        $this->on($this->admin)->post(route('templates.publish', ['mail', self::KEY]))->assertRedirect($this->page())->assertSessionHas('error');
        $this->assertSame(0, MessageText::count());
    }

    public function test_every_fact_can_be_renamed_and_removed(): void
    {
        $url = route('templates.draft', $this->ref->toArray());
        $facts = fn (): array => Drafts::of($this->admin, $this->ref)->content['facts'];

        $this->on($this->admin)->post($url, ['fields' => ['facts' => ['none' => '1', 4 => ['key' => 'project', 'label' => 'المنصة']]]])->assertRedirect($this->page());
        $this->assertSame([['key' => 'project', 'label' => 'المنصة']], $facts());

        $this->on($this->admin)->post($url, ['fields' => ['facts' => ['none' => '1']]])->assertRedirect($this->page());
        $this->assertSame([], $facts());
    }

    public function test_without_script_the_form_saves_copies_and_restores_a_field(): void
    {
        $url = route('templates.draft', $this->ref->toArray());
        $female = $this->ref->with(MessageVariant::ArabicFemale);

        $this->on($this->admin)->post($url, ['fields' => ['subject' => 'أول'], 'options' => ['cc' => 'team@example.sa']])->assertRedirect($this->page())->assertSessionHas('notice');
        $this->assertSame(['cc' => ['team@example.sa']], Drafts::of($this->admin, $this->ref->with(MessageVariant::All))->content);

        $this->on($this->admin)->post($url, ['copy' => '1', 'fields' => ['subject' => 'ثانٍ']])->assertRedirect($this->page($female));
        $this->assertSame(['subject' => 'ثانٍ'], Drafts::of($this->admin, $female)->content);

        $this->on($this->admin)->post($url, ['reset' => 'subject', 'fields' => ['subject' => 'ثانٍ']])->assertRedirect($this->page());
        $this->assertNull(Drafts::of($this->admin, $this->ref));
    }

    public function test_a_locked_message_is_never_copied_or_stopped(): void
    {
        $ref = new MessageRef(MessageChannel::Mail, 'account.code', MessageVariant::ArabicMale);
        $this->on($this->admin)->get($this->page($ref))->assertOk()
            ->assertDontSee('options[cc]', false)->assertDontSee(route('templates.toggle', ['mail', 'account.code']))
            ->assertSee(__('templates.locked.message', [], 'ar'))->assertSee(__('template_editor.options.alone', [], 'ar'));

        $this->on($this->admin)->postJson(route('templates.draft', $ref->toArray()), ['options' => ['cc' => 'team@example.sa']])->assertOk();
        $this->assertSame(0, MessageDraft::count());
    }

    public function test_publishing_and_discarding_return_to_the_same_version(): void
    {
        $english = $this->ref->with(MessageVariant::EnglishFemale);
        $this->write(['subject' => 'Your contract {project}'], $english);
        $this->on($this->admin)->from($this->page($english))->post(route('templates.publish', ['mail', self::KEY]))->assertRedirect($this->page($english))->assertSessionHas('notice');
        $this->assertSame('Your contract {project}', MessageText::sole()->content['subject']);

        $this->write(['subject' => 'Other'], $english);
        $this->on($this->admin)->from($this->page($english))->post(route('templates.discard', ['mail', self::KEY]))->assertRedirect($this->page($english))->assertSessionHas('notice');
        $this->assertSame([0, 'Your contract {project}'], [MessageDraft::count(), MessageText::sole()->content['subject']]);

        $this->on($this->admin)->from('https://elsewhere.example/x')->post(route('templates.publish', 'mail'))->assertRedirect(route('templates.index', 'mail'));
    }

    public function test_a_change_published_meanwhile_stops_the_draft_once(): void
    {
        $other = $this->staff('admin2@wesalinnovation.sa', PortalSystem::Admin, 'system_admin');
        $this->write(['subject' => 'مسودتي']);
        Drafts::save($other, $this->ref, ['subject' => 'سبقك غيرك'], 0);
        Publisher::publish($other, MessageChannel::Mail);

        $this->on($this->admin)->get($this->page())->assertOk()->assertSee(__('template_editor.stale', [], 'ar'))->assertSee('سبقك غيرك');
        $this->on($this->admin)->post(route('templates.publish', ['mail', self::KEY]))->assertRedirect($this->page())->assertSessionHas('error');
        $this->assertSame('سبقك غيرك', MessageText::sole()->content['subject']);

        $this->on($this->admin)->post(route('templates.publish', ['mail', self::KEY]))->assertSessionHas('notice');
        $this->assertSame('مسودتي', MessageText::sole()->content['subject']);
    }

    public function test_the_original_text_returns_at_once(): void
    {
        $this->write(['subject' => 'منشور']);
        Publisher::publish($this->admin, MessageChannel::Mail);
        $this->write(['action' => 'مسودة']);

        $this->on($this->admin)->from($this->page())->post(route('templates.restore', ['mail', self::KEY]))->assertRedirect($this->page())->assertSessionHas('notice');
        $this->assertSame(0, MessageDraft::count());
        $this->on($this->admin)->get($this->page())->assertDontSee('value="منشور"', false);
    }

    public function test_the_general_template_is_edited_like_any_message(): void
    {
        Exceptions::fake();
        $ref = new MessageRef(MessageChannel::Mail, Catalog::GENERAL, MessageVariant::ArabicMale);
        $this->on($this->admin)->post(route('templates.draft', $ref->toArray()), ['fields' => ['honorific' => '0', 'salam' => '0', 'signoff' => 'مع التقدير']])->assertRedirect(route('templates.general', 'ar-m'));
        $this->assertSame(['salam' => false, 'honorific' => false, 'signoff' => 'مع التقدير'], array_replace(['salam' => null, 'honorific' => null], Drafts::of($this->admin, $ref)->content));

        $this->on($this->admin)->from(route('templates.general', 'ar-m'))->post(route('templates.publish', ['mail', Catalog::GENERAL]))->assertRedirect(route('templates.general', 'ar-m'));
        $this->on($this->admin)->get(route('templates.preview', $this->ref->toArray()))->assertSee('مع التقدير');
        Exceptions::assertNothingReported();
    }
}
