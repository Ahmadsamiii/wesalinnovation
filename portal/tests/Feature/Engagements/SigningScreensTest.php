<?php

namespace Tests\Feature\Engagements;

use App\Enums\MemberRole;
use App\Http\Middleware\SetLocale;
use App\Mail\EngagementCodeMail;
use App\Mail\EngagementMail;
use App\Models\Engagement;
use App\Models\User;
use App\Support\Engagements\EngagementFlow;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

/** شاشات القرار والتوقيع: من يفتحها، وما يظهر له، وما يحدث بعد فعله. */
class SigningScreensTest extends EngagementTestCase
{
    /** أكواد الرد بهذا الترتيب. والعميل ومقدم خدمة آخر ومن لا دور له لا يعرفون بوجود العقد. */
    private const WHO = ['admin', 'pm', 'lawyer', 'ceo', 'person', 'other', 'owner', 'none'];

    /** @var array<string, User> */
    private array $people = [];

    /** عدد الرسائل التي سُئل عنها. */
    private int $read = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_a_contract_goes_from_the_form_to_an_open_project(): void
    {
        config(['portal.copy_to' => 'copy@wesalinnovation.sa']);
        $this->on($this->pm)->post(route('engagements.store', $this->project), $this->form(['then' => 'preview', 'proof' => $this->proofFile()]))->assertSessionHasNoErrors();
        $engagement = Engagement::sole();
        $page = $this->on($this->pm)->get($this->at('show', $engagement))->assertOk();
        $page->assertSee('إرسال إلى المدير التنفيذي')->assertSee(route('engagements.edit', $engagement), false);
        $this->on($this->pm)->post($this->at('send', $engagement), ['step' => 'draft', 'version' => null])->assertRedirect($this->at('show', $engagement));
        $this->assertSame(['ceo ceo@wesalinnovation.sa + copy@wesalinnovation.sa'], $this->letters());

        $this->on($this->ceo)->get(route('home'))->assertSee($this->at('show', $engagement), false);
        $this->on($this->ceo)->get($this->at('show', $engagement))->assertOk()->assertSee('موافقة وتوقيع')->assertSee('إعادة مع ملاحظة')
            ->assertSee(route('engagements.proof', $engagement), false)->assertSee('مطابقة رقم الهوية')->assertSee('2,000');
        $this->signs($this->ceo, $engagement)->assertSessionHas('notice', 'تم توقيع العقد، وأُرسل إلى مقدم الخدمة.');
        $this->assertSame(['sign '.self::PERSON], $this->letters());

        $this->activated();
        $person = $this->person();
        $this->on($person)->get($this->at('show', $engagement))->assertOk()->assertSee('توقيع العقد')->assertSee('طلب تعديل')
            ->assertSee('0500000000')->assertDontSee('مسار العقد')->assertDontSee('proof');
        $this->on($person)->get(route('projects.show', $this->project))->assertNotFound();
        $this->signs($person, $engagement)->assertSessionHas('notice', 'اكتمل توقيع الطرفين، وأصبح العقد نافذًا.');
        $this->assertSame(['signed pm@wesalinnovation.sa + copy@wesalinnovation.sa', 'copy '.self::PERSON], $this->letters());
        $this->opensOnTime($person, $engagement->fresh());
    }

    /** يُفتح المشروع في أول أيام العقد، ويُغلق بعد آخرها. */
    private function opensOnTime(User $person, Engagement $engagement): void
    {
        $this->assertTrue($engagement->isDone());
        $url = route('projects.show', $this->project);
        $this->on($person)->get($this->at('show', $engagement))->assertSee('اكتمل توقيع العقد')->assertSee('10 يناير 2027')
            ->assertSee($this->at('pdf', $engagement), false)->assertSee('data-signed="s'.$engagement->id.'"', false)->assertDontSee('href="'.$url.'"', false);
        $this->on($person)->get($url)->assertNotFound();
        $this->on($person)->get(route('home'))->assertSee('مكتمل التوقيع ولم تبدأ مدته');

        $this->travelTo($engagement->starts_on->setTime(9, 0));
        $this->on($person)->get($this->at('show', $engagement))->assertSee('href="'.$url.'"', false);
        $this->on($person)->get($url)->assertOk();
        $this->travelTo($engagement->ends_on->addDay()->setTime(9, 0));
        $this->on($person)->get($url)->assertNotFound();
        $this->on($person)->get($this->at('show', $engagement))->assertOk()->assertDontSee('href="'.$url.'"', false);
    }

    public function test_activating_the_account_lands_on_the_contract_that_waits(): void
    {
        $engagement = $this->reached('person');
        $this->activated()->assertRedirect($this->at('show', $engagement));
        $this->person('sami@provider.example');

        // عقد أُلغي قبل التفعيل: الدعوة لم تعد قائمة.
        $other = $this->reached('person', $this->newEngagement(['email' => 'other@provider.example']));
        $link = $this->letter('sign', 'other@provider.example')->activation;
        EngagementFlow::cancel($other, $this->pm, [], 'تغيّر النطاق');
        $this->post('/logout');
        $this->post($link, $this->activation())->assertOk()->assertDontSee('name="password"', false);
        $this->assertGuest();
    }

    public function test_a_wrong_code_or_an_old_drawing_signs_nothing(): void
    {
        $engagement = $this->reached('ceo');
        $this->on($this->ceo)->get($this->at('code', $engagement))->assertRedirect($this->at('sign', $engagement));
        $this->on($this->ceo)->post($this->at('sign.store', $engagement), ['step' => 'ceo', 'version' => $engagement->current_version_id])->assertSessionHasErrors(['strokes', 'consent']);
        $this->draws($this->ceo, $engagement)->assertRedirect($this->at('code', $engagement));
        $code = $this->mailedCode();
        $this->get($this->at('code', $engagement))->assertOk()->assertSee('name="digits[]"', false);
        $this->from($this->at('code', $engagement))->post($this->at('code.confirm', $engagement), $this->boxes($this->wrongCode($code)))
            ->assertRedirect($this->at('code', $engagement))->assertSessionHasErrors('code');
        $this->assertSame('ceo', $engagement->fresh()->step);
        $this->assertSame(0, $engagement->signatures()->count());

        // رمز عقد لا يوقّع غيره.
        $second = $this->reached('ceo', $this->newEngagement(['email' => 'other@provider.example']));
        $this->post($this->at('code.confirm', $second), $this->boxes($code))->assertRedirect($this->at('sign', $second));
        $this->assertSame('ceo', $second->fresh()->step);
        $this->post($this->at('code.confirm', $engagement), $this->boxes($code))->assertRedirect($this->at('show', $engagement));
        $this->assertSame('person', $engagement->fresh()->step);
    }

    public function test_the_code_can_be_sent_again(): void
    {
        $engagement = $this->reached('ceo');
        $this->draws($this->ceo, $engagement);
        $this->travel(2)->minutes();
        $this->post($this->at('code.resend', $engagement))->assertRedirect($this->at('code', $engagement))->assertSessionHas('notice');
        $this->assertCount(2, Mail::sent(EngagementCodeMail::class));
        $this->assertSame([], Mail::sent(EngagementCodeMail::class)->last()->cc);
        $this->post($this->at('code.confirm', $engagement), $this->boxes($this->mailedCode()))->assertRedirect($this->at('show', $engagement));
        $this->assertSame('person', $engagement->fresh()->step);
    }

    public function test_a_page_of_an_older_version_changes_nothing(): void
    {
        $engagement = $this->reached('ceo');
        $old = ['step' => 'ceo', 'version' => $engagement->current_version_id];
        $this->draws($this->ceo, $engagement);
        $code = $this->mailedCode();
        // عاد العقد وأُرسلت نسخة ثانية بينما الصفحة مفتوحة.
        $second = $this->reached('ceo', EngagementFlow::return($engagement, $this->ceo, [], 'ملاحظة'));
        $this->assertNotSame($old['version'], $second->current_version_id);

        $stale = fn (TestResponse $answer): TestResponse => $answer->assertRedirect($this->at('show', $engagement))->assertSessionHas('error', __('engagements.server.stale'));
        $stale($this->post($this->at('code.confirm', $engagement), $this->boxes($code)));
        $stale($this->post($this->at('sign.store', $engagement), $old + ['strokes' => $this->strokes(), 'consent' => '1']));
        $stale($this->post($this->at('return', $engagement), $old + ['note' => 'ملاحظة متأخرة']));
        $this->assertSame(['ceo', 0, 1], [$engagement->fresh()->step, $engagement->signatures()->count(), $engagement->notes()->count()]);

        // ما أُلغي في صفحة أخرى يُفتح على حالته.
        EngagementFlow::cancel($second, $this->pm, [], 'تغيّر النطاق');
        $stale($this->post($this->at('sign.store', $engagement), ['step' => 'ceo', 'version' => $second->current_version_id, 'strokes' => $this->strokes(), 'consent' => '1']));
        $this->get($this->at('sign', $engagement))->assertRedirect($this->at('show', $engagement));
    }

    public function test_a_page_opened_before_the_first_sending_changes_nothing(): void
    {
        $engagement = $this->newEngagement();
        // صفحة لا نسخة فيها بعد، تبقى مفتوحة بينما يُرسل العقد ويعود ويُعدّل.
        $old = ['step' => 'draft', 'version' => ''];
        $this->on($this->pm)->post($this->at('send', $engagement), $old)->assertSessionHas('notice');
        $engagement = EngagementFlow::return($engagement->fresh(), $this->ceo, [], 'ملاحظة');
        $form = $this->form(['address' => '9 شارع التجربة، أبها', 'then' => 'save']);
        $this->post($this->at('update', $engagement), $this->seen($engagement) + $form)->assertSessionHasNoErrors()->assertSessionHas('notice');

        foreach ([['send', $old], ['update', $old + $this->form(['address' => 'عنوان قديم'])], ['cancel', $old + ['reason' => 'سبب']]] as [$route, $data]) {
            $this->post($this->at($route, $engagement), $data)->assertRedirect($this->at('show', $engagement))->assertSessionHas('error', __('engagements.server.stale'));
        }

        $engagement->refresh();
        $this->assertSame(['draft', '9 شارع التجربة، أبها', 1], [$engagement->step, $engagement->input['address'], $engagement->versions()->count()]);
        $this->post($this->at('send', $engagement), $this->seen($engagement))->assertSessionHas('notice');
        $this->assertSame(2, $engagement->versions()->count());
    }

    public function test_the_person_does_not_see_new_figures_before_the_company_signs_them(): void
    {
        $engagement = $this->reached('person');
        $person = $this->person();
        $this->on($person)->get($this->at('show', $engagement))->assertSee('2,000');
        $engagement = EngagementFlow::return($engagement, $person, [], 'أحتاج إلى مدة أطول');
        $payments = [['amount' => '9899.25'] + $this->form()['payments'][0]];
        $this->on($this->pm)->post($this->at('update', $engagement), $this->seen($engagement) + $this->form(['service' => 'خدمة معدّلة', 'days' => '45', 'payments' => $payments]))->assertSessionHasNoErrors();

        $hidden = fn (): TestResponse => $this->on($person)->get($this->at('show', $engagement))->assertOk()->assertDontSee('9,899.25')->assertDontSee('خدمة معدّلة')->assertDontSee('45 يوم')
            ->assertSee('0500000000');
        $hidden()->assertSee('العقد قيد التعديل');
        $this->assertSame('9,899.25', $this->amount($this->pm, $engagement));
        $sent = $this->reached('ceo', $engagement->fresh());
        $hidden();
        // وعقد أُعيد وعُدّل ثم أُلغي: لا يظهر له ما لم يوقّعه أحد.
        EngagementFlow::cancel($sent, $this->pm, [], 'تغيّر النطاق');
        $hidden();
        $second = $this->reached('person');
        $this->assertSame('2,000', $this->amount($person, $second));
    }

    /** قيمة العقد كما تظهر في ملخصه لهذا المستخدم. */
    private function amount(User $by, Engagement $engagement): string
    {
        $html = $this->on($by)->get($this->at('show', $engagement))->assertOk()->getContent();
        $this->assertSame(1, preg_match('~<dt>قيمة العقد</dt><dd>(.*?)</dd>~s', $html, $found));
        preg_match('/[\d,]+(?:\.\d+)?/', strip_tags($found[1]), $number);

        return $number[0];
    }

    public function test_the_bar_on_a_phone_opens_the_note_form(): void
    {
        $engagement = $this->reached('ceo');
        $page = $this->on($this->ceo)->get($this->at('show', $engagement))->assertOk()->getContent();
        // الرابط يعمل بلا برمجة، والسمة تفتح به contract-common.js النموذج.
        $this->assertMatchesRegularExpression('~<div class="bar">\s*<a class="lk" href="#decision-title" data-open-return>~', $page);
        $this->assertStringContainsString('[data-open-return]', file_get_contents(public_path('js/contract-common.js')));
    }

    public function test_the_ceo_and_the_person_return_it_with_a_note(): void
    {
        $engagement = $this->reached('ceo');
        $this->on($this->ceo)->post($this->at('return', $engagement), $this->seen($engagement))->assertSessionHasErrors('note');
        $this->post($this->at('return', $engagement), $this->seen($engagement) + ['note' => 'معيار الاعتماد غير واضح'])->assertSessionHas('notice', 'تمت إعادة العقد إلى مدير المشروع.');
        $this->assertSame(['returned pm@wesalinnovation.sa'], array_slice($this->letters(), -1));
        $this->on($this->pm)->get(route('home'))->assertSee($this->at('show', $engagement), false);
        $this->get($this->at('show', $engagement))->assertSee('معيار الاعتماد غير واضح')->assertSee(route('engagements.edit', $engagement), false);

        $engagement = $this->reached('person', $engagement->fresh());
        $this->letters();
        $person = $this->person();
        $this->on($person)->get($this->at('show', $engagement))->assertDontSee('معيار الاعتماد غير واضح');
        $this->post($this->at('return', $engagement), $this->seen($engagement) + ['note' => 'أحتاج إلى خمسة أيام إضافية'])->assertSessionHas('notice', 'تم إرسال طلب التعديل إلى مدير المشروع.');
        $this->assertSame(['returned pm@wesalinnovation.sa'], $this->letters());
        // العقد قيد التعديل: يبقى طلبه ظاهرًا له، ولا يظهر نص عقد لم يعد قائمًا.
        $this->on($person)->get($this->at('show', $engagement))->assertOk()->assertSee('أحتاج إلى خمسة أيام إضافية')->assertDontSee('class="doc', false)->assertDontSee($this->at('pdf', $engagement), false);
        $this->on($this->pm)->get($this->at('show', $engagement))->assertSee('أحتاج إلى خمسة أيام إضافية')->assertSee('معيار الاعتماد غير واضح');
        $this->assertSame(0, $engagement->signatures()->where('party', 'person')->count());
    }

    public function test_the_lawyer_approves_only_when_the_role_is_filled(): void
    {
        $this->on($this->pm)->get($this->at('show', $this->newEngagement()))->assertDontSee('مراجعة الشؤون القانونية');
        $this->withLegal();
        $engagement = $this->reached('legal');
        $this->on($this->lawyer)->get(route('home'))->assertSee($this->at('show', $engagement), false);
        $this->get($this->at('show', $engagement))->assertOk()->assertSee('اعتماد العقد')->assertSee('إعادة مع ملاحظة')->assertDontSee('موافقة وتوقيع');
        $this->post($this->at('approve', $engagement), $this->seen($engagement))->assertRedirect($this->at('show', $engagement))->assertSessionHas('notice');
        $this->assertSame('ceo', $engagement->fresh()->step);
        $this->get($this->at('show', $engagement))->assertDontSee(route('engagements.approve', $engagement), false);
    }

    public function test_every_role_gets_the_right_answer_on_every_route(): void
    {
        $this->withLegal();
        $this->everyone();
        $all = '200 200 200 200 200 404 404 404';
        $staff = '200 200 200 200 404 404 404 404';
        $moved = '302 302 302 302 302 404 404 404';

        foreach (['draft' => $staff, 'legal' => $staff, 'ceo' => $staff, 'person' => $all, 'done' => $all] as $step => $codes) {
            $engagement = $this->reached($step);
            // مقدم الخدمة مرتبط بالعقد منذ وصوله إليه أول مرة.
            $this->answers($codes, 'show', $engagement);
            $this->answers(['ceo' => '302 302 302 200 404 404 404 404', 'person' => '302 302 302 302 200 404 404 404', 'done' => $moved][$step] ?? '302 302 302 302 404 404 404 404', 'sign', $engagement);
        }

        $this->answers($staff, 'proof', $engagement);
        $this->answers($all, 'pdf', $engagement);
    }

    public function test_every_role_gets_the_right_answer_on_every_action(): void
    {
        $this->withLegal();
        $this->everyone();
        $drawn = ['strokes' => $this->strokes(), 'consent' => '1'];

        $legal = $this->reached('legal');
        $this->answers('302 403 302 403 404 404 404 404', 'approve', $legal, []);
        $this->answers('302 403 302 403 404 404 404 404', 'return', $legal, ['note' => 'ملاحظة']);
        $ceo = $this->reached('ceo');
        $this->answers('302 403 403 302 404 404 404 404', 'return', $ceo, ['note' => 'ملاحظة']);
        $this->answers('403 403 403 302 404 404 404 404', 'code.confirm', $ceo, ['digits' => str_split('123456')]);
        $this->answers('403 403 403 302 404 404 404 404', 'sign.store', $ceo, $drawn);
        $this->answers('403 403 403 302 404 404 404 404', 'code.resend', $ceo, []);
        $person = $this->reached('person');
        $this->answers('403 403 403 403 302 404 404 404', 'return', $person, ['note' => 'ملاحظة']);
        $this->answers('403 403 403 403 302 404 404 404', 'sign.store', $person, $drawn);
        $this->answers('403 403 403 403 302 404 404 404', 'code.resend', $person, []);
        $this->answers('302 302 403 403 403 404 404 404', 'cancel', $person, ['reason' => 'سبب']);
        auth()->logout();
        $this->flushSession()->get($this->at('show', $person))->assertRedirect(route('login'));
    }

    public function test_the_project_manager_sees_what_is_left_to_do(): void
    {
        $draft = $this->newEngagement(['address' => ''], proof: false);
        $this->on($this->pm)->get($this->at('show', $draft))->assertSee('ما يلزم قبل الإرسال')->assertDontSee('action="'.$this->at('send', $draft).'"', false)
            ->assertSee('action="'.$this->at('cancel', $draft).'"', false);
        $delivery = $this->reached('done');
        $this->get($this->at('show', $delivery))->assertSee($this->at('extend', $delivery), false)->assertDontSee($this->at('launch', $delivery), false)->assertSee($this->at('end', $delivery), false);
        $support = $this->reached('done', $this->newEngagement($this->support()));
        $this->get($this->at('show', $support))->assertSee($this->at('launch', $support), false)->assertDontSee($this->at('extend', $support), false);
        // ملاحظة الإنهاء تبقى لمن يعمل للشركة، وللمقدم حالة العقد.
        $this->post($this->at('end', $delivery), ['reason' => 'لم تُسلَّم المخرجات'])->assertRedirect($this->at('show', $delivery));
        $this->get($this->at('show', $delivery))->assertSee('لم تُسلَّم المخرجات')->assertDontSee($this->at('extend', $delivery), false);
    }

    public function test_the_screens_read_in_english_without_an_arabic_letter(): void
    {
        $this->withLegal();
        $this->pm->forceFill(['name_en' => 'Noura Sample'])->save();
        $engagement = $this->newEngagement(['email' => self::PERSON], 'en');

        foreach (['draft' => $this->pm, 'legal' => $this->lawyer, 'ceo' => $this->ceo, 'person' => null, 'done' => null] as $step => $user) {
            $engagement = $this->reached($step, $engagement);
            $user ??= $this->person();

            foreach (in_array($step, ['ceo', 'person'], true) ? ['show', 'sign', 'code'] : ['show'] as $name) {
                $name === 'code' && $this->draws($user, $engagement);
                $this->english($user, $this->at($name, $engagement), $step.' '.$name);
            }

            $this->english($user, route('home'), $step.' home');
        }

        $this->english($this->pm, $this->at('show', $engagement), 'done pm');

        // العقد بالعربية والواجهة بالإنجليزية: اسم الموقّع وصفته بلغة الواجهة.
        $arabic = $this->reached('person', $this->newEngagement(['email' => 'other@provider.example']));
        $this->english($this->person('other@provider.example'), $this->at('sign', $arabic), 'arabic sign');
    }

    /** ما يُكتب في نص الصفحة وفي تلميحاتها، عدا الشعار واسم اللغة الأخرى. */
    private function english(User $user, string $url, string $key): void
    {
        $html = $this->on($user)->withUnencryptedCookie(SetLocale::COOKIE, 'en')->get($url)->assertOk()->getContent();
        $html = preg_replace(['~<a[^>]*href="[^"]*language/ar".*?</a>~s', '~<svg.*?</svg>~s', '~<script.*?</script>~s'], '', $html);
        $this->assertNoArabic($html, $key);
        preg_match_all('~(?:aria-label|placeholder|title|alt)="([^"]*)"~', $html, $found);
        $this->assertNoArabic(implode(' ', $found[1]), $key.' labels');
    }

    /** @param array<string, mixed>|null $data فارغ: فتح الصفحة */
    private function answers(string $codes, string $name, Engagement $engagement, ?array $data = null): void
    {
        $seen = [];
        $row = (array) DB::table('engagements')->find($engagement->id);

        foreach (self::WHO as $who) {
            $this->on($this->people[$who]);
            $answer = $data === null ? $this->get($this->at($name, $engagement)) : $this->post($this->at($name, $engagement), $data + $this->seen($engagement));
            $answer->getStatusCode() === 302 && $answer->assertSessionHasNoErrors()->assertSessionMissing('error');
            $seen[] = $answer->getStatusCode();
            // كل صفة تجرّب من الحالة نفسها، فلا يمنعها ما فعله من قبلها.
            DB::table('engagements')->where('id', $engagement->id)->update($row);
        }

        $this->assertSame($codes, implode(' ', $seen), $name.' at '.$engagement->step.': '.implode(' ', self::WHO));
    }

    /** مقدم خدمة آخر، والعميل صاحب المشروع، ومن لا دور له في الشركة. */
    private function everyone(): void
    {
        $this->reached('person', $this->newEngagement(['email' => 'other@provider.example']));
        $this->reached('person', $this->newEngagement());
        $this->project->members()->firstOrCreate(['user_id' => $this->owner->id], ['role' => MemberRole::Owner]);
        $this->people = [
            'admin' => $this->admin(), 'pm' => $this->pm, 'lawyer' => $this->lawyer, 'ceo' => $this->ceo, 'person' => $this->person(),
            'other' => $this->person('other@provider.example'), 'owner' => $this->owner, 'none' => $this->staff('none@wesalinnovation.sa'),
        ];
    }

    private function at(string $name, Engagement $engagement): string
    {
        return route('engagements.'.$name, $engagement->id);
    }

    /** @return array{step: string, version: ?int} */
    private function seen(Engagement $engagement): array
    {
        return ['step' => $engagement->step, 'version' => $engagement->current_version_id];
    }

    private function draws(User $by, Engagement $engagement): TestResponse
    {
        $engagement = $engagement->fresh();
        $this->on($by)->get($this->at('sign', $engagement))->assertOk()->assertSee('data-key="sign.s'.$engagement->id.'.', false);

        return $this->post($this->at('sign.store', $engagement), $this->seen($engagement) + ['strokes' => $this->strokes(), 'consent' => '1'])->assertSessionHasNoErrors();
    }

    private function signs(User $by, Engagement $engagement): TestResponse
    {
        $this->draws($by, $engagement);

        return $this->post($this->at('code.confirm', $engagement), $this->boxes($this->mailedCode()))->assertRedirect($this->at('show', $engagement));
    }

    private function mailedCode(): string
    {
        return Mail::sent(EngagementCodeMail::class)->last()->code;
    }

    private function letter(string $key, string $to): EngagementMail
    {
        app(DeferredCallbackCollection::class)->invoke();

        return Mail::sent(EngagementMail::class, fn (EngagementMail $mail): bool => $mail->key === $key && $mail->hasTo($to))->last();
    }

    private function activated(): TestResponse
    {
        $this->post('/logout');

        return $this->post($this->letter('sign', self::PERSON)->activation, $this->activation());
    }

    /**
     * ما أُرسل منذ آخر سؤال: مفتاح الرسالة ومن وصلته، ثم من وصلته نسخة منها.
     *
     * @return list<string>
     */
    private function letters(): array
    {
        app(DeferredCallbackCollection::class)->invoke();
        $mails = Mail::sent(EngagementMail::class);
        $new = $mails->slice($this->read);
        $this->read = $mails->count();

        return $new->map(fn (EngagementMail $mail): string => implode(' + ', [$mail->key.' '.$mail->to[0]['address'], ...array_column($mail->cc, 'address')]))->values()->all();
    }
}
