<?php

namespace Tests\Feature\Admin;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Enums\PortalSystem;
use App\Http\Middleware\RequireSystemAdmin;
use App\Http\Middleware\SetLocale;
use App\Models\AuditLog;
use App\Models\MessageSwitch;
use App\Models\User;
use App\Support\Templates\Catalog;
use App\Support\Templates\Drafts;
use App\Support\Templates\MessageRef;
use App\Support\Templates\Publisher;
use App\Support\Templates\Switches;
use Illuminate\Testing\TestResponse;

/** قائمة قوالب الرسائل: من يفتحها، وما تعرضه كل قناة، والبحث والتصفية، ومفاتيح الإرسال. */
class TemplateListTest extends AdminTestCase
{
    /** لا يُكتفى بأدوار الاختبار الأخرى: كل دور في البوابة عدا مدير النظام. */
    public function test_no_other_role_opens_or_uses_the_section(): void
    {
        $people = [User::factory()->create(), $this->client(), ...array_map(
            fn (array $role): User => $this->holder(...$role),
            array_filter($this->roles(), fn (array $role): bool => $role[1] !== 'system_admin'),
        )];
        $this->assertGreaterThan(10, count($people));

        foreach ($people as $person) {
            $this->signedIn($person)->get(route('templates.index'))->assertNotFound();
            $this->post(route('templates.channel', 'mail'), ['on' => 0])->assertNotFound();
            $this->post(route('templates.toggle', ['mail', 'contract.sign']), ['on' => 0])->assertNotFound();
        }

        $this->assertSame(0, MessageSwitch::count());
    }

    public function test_a_guest_signs_in_first_and_every_route_is_for_the_admin(): void
    {
        $this->get(route('templates.index'))->assertRedirect(route('login'));

        foreach (app('router')->getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'templates.')) {
                $this->assertContains(RequireSystemAdmin::class, $route->gatherMiddleware(), $route->getName());
            }
        }
    }

    public function test_every_channel_opens_in_both_languages_for_both_genders(): void
    {
        foreach (['male', 'female'] as $gender) {
            $this->admin->update(['gender' => $gender]);

            foreach (MessageChannel::cases() as $channel) {
                $url = route('templates.index', $channel);
                $page = $this->signedIn($this->admin)->get($url)->assertOk()->assertSee('قوالب الرسائل')->getContent();
                $this->assertDoesNotMatchRegularExpression('/templates\.[a-z_]+\.|admin\.tabs/', strip_tags($page));
                $english = $this->withUnencryptedCookie(SetLocale::COOKIE, 'en')->get($url)->assertOk()->assertSee('Message templates')->getContent();
                $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $english, $url);
                $this->withUnencryptedCookie(SetLocale::COOKIE, 'ar');
            }
        }

        $this->get('/admin/templates/fax')->assertNotFound();
    }

    public function test_the_side_menu_and_the_counts_come_from_the_catalogue(): void
    {
        $this->signedIn($this->admin)->get(route('admin.users'))->assertSee('href="'.route('templates.index').'"', false);
        $page = $this->get(route('templates.index'))->assertSeeInOrder([__('message_templates.systems.account'), __('portal.system.projects.name'), __('portal.system.legal.name')]);

        foreach (MessageChannel::cases() as $channel) {
            $page->assertSee('<b>'.count(Catalog::keys($channel)).'</b>', false);
        }

        // يظهر أول كل نظام، وبقيته من رابطها.
        $page->assertSee('m-contract-data')->assertDontSee('m-contract-r-ceo-sign');
        $this->get(route('templates.index', ['mail', 'system' => 'legal']))->assertSee('m-contract-r-ceo-sign');
    }

    public function test_the_search_reads_names_and_texts(): void
    {
        $this->publish('contract.sign', ['subject' => 'عبارة فريدة للبحث.']);

        $this->list(['q' => 'رمز توقيع العقد'])->assertSee('m-contract-sign-code')->assertDontSee('m-account-reset')->assertSee('رسالة واحدة في نتيجة البحث.');
        $this->list(['q' => 'عباره فريده'])->assertSee('m-contract-sign"', false)->assertSee('رسالة واحدة في نتيجة البحث.');
        $this->list(['q' => '%'])->assertSee(__('templates.none.title.message'));
        $this->list(['q' => 'لا توجد كلمة كهذه'])->assertSee(__('templates.none.reset.message'));
        $this->get(route('templates.index').'?q[]=x&who[]=y&state=nothing&system=<b>')->assertOk()->assertSee('m-account-code');
        $this->withUnencryptedCookie(SetLocale::COOKIE, 'en')->get(route('templates.index', ['mail', 'q' => 'SIGNING code']))->assertSee('2 messages found.');
    }

    public function test_the_filters_and_the_way_out_of_them(): void
    {
        $this->publish('contract.sign', ['subject' => 'نص منشور.']);
        $this->draft('contract.signed', ['subject' => 'نص في مسودة.']);
        Switches::set($this->admin, MessageChannel::Mail, 'contract.late', false);

        $this->list(['state' => 'edited'])->assertSee('m-contract-sign"', false)->assertDontSee('m-contract-signed');
        $this->list(['state' => 'draft'])->assertSee('m-contract-signed')->assertDontSee('m-contract-sign"', false);
        $this->list(['state' => 'off'])->assertSee('m-contract-late')->assertDontSee('m-contract-data')->assertSee('متوقفة (1)');
        $this->list(['who' => 'specialists'])->assertSee('m-contract-drafting')->assertDontSee('m-contract-data"', false);
        $this->list(['who' => 'clients', 'q' => 'صياغة العقد'])->assertSee('خارج التصفية المختارة')->assertSee(__('templates.none.widen.message'));
        // المسودة لصاحبها وحده.
        $this->signedIn($this->holder(PortalSystem::Admin, 'system_admin'))->get(route('templates.index', ['mail', 'state' => 'draft']))->assertDontSee('m-contract-signed');
    }

    public function test_a_message_is_stopped_and_started_from_its_row(): void
    {
        $url = route('templates.toggle', ['channel' => 'mail', 'template' => 'contract.sign', 'q' => 'توقيع']);
        $this->signedIn($this->admin)->post($url, ['on' => 0])->assertRedirect(route('templates.index', ['mail', 'q' => 'توقيع']).'#m-contract-sign');
        $this->assertFalse(Switches::sends(MessageChannel::Mail, 'contract.sign'));
        $this->assertTrue(Switches::sends(MessageChannel::Notice, 'contract.sign'));
        $this->assertSame(1, AuditLog::where('action', 'messages_stopped')->count());

        $this->post($url, ['on' => 1, 'variant' => 'ar-f'])->assertRedirect(route('templates.show', ['mail', 'contract.sign', 'ar-f']));
        $this->assertTrue(Switches::sends(MessageChannel::Mail, 'contract.sign'));
        $this->post($url)->assertSessionHasErrors('on');
    }

    public function test_security_messages_have_no_switch_and_refuse_one(): void
    {
        $page = $this->list(['q' => 'رمز التحقق'])->assertSee(__('templates.locked.message'))->getContent();
        $this->assertStringNotContainsString(route('templates.toggle', ['mail', 'account.code']), $page);

        $this->post(route('templates.toggle', ['mail', 'account.code']), ['on' => 0])->assertSessionHas('error', __('message_templates.errors.locked'));
        $this->post(route('templates.toggle', ['mail', 'general']), ['on' => 0])->assertNotFound();
        $this->post(route('templates.toggle', ['mail', 'contract.unknown']), ['on' => 0])->assertNotFound();
        $this->assertSame(0, MessageSwitch::count());
    }

    public function test_the_master_switch_stops_the_channel_alone(): void
    {
        $this->list()->assertSee(__('templates.master.mail.ask'))->assertDontSee(__('templates.master.mail.off'));
        $this->post(route('templates.channel', 'mail'), ['on' => 0])->assertRedirect(route('templates.index', 'mail'))->assertSessionHas('notice', __('templates.master.mail.stopped'));
        $this->assertFalse(Switches::sends(MessageChannel::Mail, 'contract.sign'));
        $this->assertTrue(Switches::sends(MessageChannel::Mail, 'account.code'));
        $this->assertTrue(Switches::sends(MessageChannel::Notice, 'contract.sign'));

        $this->get(route('templates.index'))->assertSee(__('templates.master.mail.off'))->assertSee(__('templates.master.start'))->assertDontSee(__('templates.master.mail.ask'));
        $this->post(route('templates.channel', 'mail'), ['on' => 1]);
        $this->assertTrue(Switches::sends(MessageChannel::Mail, 'contract.sign'));
    }

    public function test_the_unconnected_channels_say_so_and_have_no_switches(): void
    {
        foreach (['sms', 'whatsapp'] as $channel) {
            $page = $this->signedIn($this->admin)->get(route('templates.index', $channel))->assertSee(__('templates.connect.'.$channel))->assertSee(__('templates.unconnected'));
            $this->assertStringNotContainsString('role="switch"', $page->getContent());
            $this->post(route('templates.channel', $channel), ['on' => 0])->assertNotFound();
            $this->post(route('templates.toggle', [$channel, 'contract.sign']), ['on' => 0])->assertNotFound();
        }
    }

    public function test_the_bar_counts_what_waits_to_be_published(): void
    {
        $this->list()->assertSee('لا توجد تعديلات بانتظار النشر.')->assertSee(__('templates.restore.nothing'))->assertDontSee('ask-discard');
        $this->draft('contract.sign', ['subject' => 'مسودة أولى.']);
        $this->draft('contract.data', ['subject' => 'مسودة ثانية.']);
        $this->list()->assertSee('تعديلان محفوظان وغير منشورين.')->assertSee('نشر تعديلين؟')->assertSee('حذف المسودتين')->assertSee('تُحذف مسودتان.');

        $this->draft('contract.data', ['subject' => '']);
        $this->list()->assertSee('يتوقف النشر حتى يُصحح خطأ واحد.')->assertSee(route('templates.show', ['mail', 'contract.data', 'ar-m']))->assertDontSee('id="ask-publish"', false);
    }

    /**
     * @param  array<string, string>  $query
     */
    private function list(array $query = []): TestResponse
    {
        return $this->signedIn($this->admin)->get(route('templates.index', ['mail'] + $query))->assertOk();
    }

    /**
     * @param  array<string, string>  $input
     */
    private function draft(string $template, array $input): void
    {
        Drafts::save($this->admin, new MessageRef(MessageChannel::Mail, $template, MessageVariant::ArabicMale), $input, 0);
    }

    /**
     * @param  array<string, string>  $input
     */
    private function publish(string $template, array $input): void
    {
        $this->draft($template, $input);
        Publisher::publish($this->admin, MessageChannel::Mail, $template);
    }

    /**
     * @return list<array{PortalSystem, string}>
     */
    private function roles(): array
    {
        return collect(PortalSystem::cases())->flatMap(fn (PortalSystem $system): array => array_map(fn (string $role): array => [$system, $role], $system->assignableRoles()))->all();
    }
}
