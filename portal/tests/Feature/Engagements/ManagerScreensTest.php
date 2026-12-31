<?php

namespace Tests\Feature\Engagements;

use App\Http\Middleware\SetLocale;
use App\Models\Engagement;
use App\Models\User;
use App\Support\Engagements\EngagementFlow;
use App\Support\Engagements\EngagementInput;
use App\Support\Riyal;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/** شاشات مدير المشروع: فريق المشروع، ونموذج العقد، وما يفعله بعد توقيعه. والقائمة العامة لمن يراها. */
class ManagerScreensTest extends EngagementTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_every_role_gets_the_right_answer_on_every_screen(): void
    {
        $this->withLegal();
        $support = $this->reached('done', $this->newEngagement($this->support()));
        $delivery = $this->reached('done');
        $draft = $this->newEngagement(['email' => 'other@provider.example']);
        $people = [
            'admin' => $this->admin(), 'pm' => $this->pm, 'lawyer' => $this->lawyer, 'ceo' => $this->ceo,
            'owner' => $this->owner, 'person' => $this->person(), 'none' => $this->staff('none@wesalinnovation.sa'),
        ];
        $this->travelTo($delivery->starts_on->setTime(9, 0));
        $form = $this->form();

        foreach ([
            ['200 200 404 404 403 403 404', route('projects.team', $this->project)],
            ['200 200 404 404 403 403 404', route('engagements.create', $this->project)],
            ['302 302 404 404 403 403 404', route('engagements.store', $this->project), $form],
            ['200 404 200 200 404 404 404', route('engagements.index')],
            ['200 200 403 403 404 404 404', route('engagements.edit', $draft)],
            ['302 302 403 403 404 404 404', route('engagements.update', $draft), $form],
            ['302 302 403 403 404 404 404', route('engagements.send', $draft), []],
            ['200 200 200 200 404 404 404', route('engagements.pdf', $draft)],
            ['302 302 403 403 404 403 404', route('engagements.launch', $support), ['launched_on' => '2027-01-10']],
            ['302 302 403 403 404 403 404', route('engagements.extend', $delivery), ['ends_on' => '2027-12-01', 'reason' => 'تأخر رد العميل']],
            ['302 302 403 403 404 403 404', route('engagements.end', $delivery), ['reason' => 'لم تُسلَّم المخرجات']],
        ] as $case) {
            $this->assertSame($case[0], $this->answers($people, $case[1], $case[2] ?? null), $case[1].': '.implode(' ', array_keys($people)));
        }
    }

    /**
     * كل صفة تجرّب من الحالة نفسها، فلا يمنعها ما فعله من قبلها.
     *
     * @param  array<string, User>  $people
     * @param  array<string, mixed>|null  $data
     */
    private function answers(array $people, string $url, ?array $data): string
    {
        $rows = DB::table('engagements')->get();
        $codes = [];

        foreach ($people as $who => $user) {
            $this->on($user);
            $answer = $data === null ? $this->get($url) : $this->post($url, $data);
            $answer->getStatusCode() === 302 && $answer->assertSessionHasNoErrors()->assertSessionMissing('error');
            $codes[] = $answer->getStatusCode();
            $rows->each(fn (object $row) => DB::table('engagements')->where('id', $row->id)->update((array) $row));
        }

        return implode(' ', $codes);
    }

    public function test_the_team_page_lists_only_the_contracts_of_its_project(): void
    {
        $page = route('projects.team', $this->project);
        $this->on($this->pm)->get($page)->assertOk()->assertSee('لا توجد عقود خدمات في هذا المشروع بعد.')->assertSee(route('engagements.create', $this->project), false);

        $signed = $this->reached('done');
        $draft = $this->newEngagement(['name' => '', 'name_en' => '', 'email' => '', 'starts_on' => '', 'id_checked' => '0']);
        $sent = $this->reached('ceo', $this->newEngagement($this->support() + ['name' => 'منى التجريبية', 'email' => 'mona@provider.example']));
        $other = $this->newProject('OTHEROFF');
        $answer = $this->get($page)->assertOk()->assertDontSee('لا توجد عقود خدمات');
        $answer->assertSeeInOrder(['منى التجريبية', 'النهاية المتوقعة', 'بانتظار المدير التنفيذي', 'عند موظف تجريبي منذ']);
        $answer->assertSeeInOrder(['مقدم الخدمة', 'لم تُحدد مدة العقد بعد', 'بانتظار الإجراء', 'مسودة']);
        $answer->assertSeeInOrder(['سامي التجريبي', "من 10\u{A0}يناير\u{A0}2027 إلى", 'مكتمل التوقيع ولم تبدأ مدته', $signed->number]);

        foreach ([$signed, $draft, $sent] as $engagement) {
            $answer->assertSee(route('engagements.show', $engagement->id), false);
        }

        // القيمة لا تُذكر في القائمة.
        $answer->assertDontSee('2,000')->assertDontSee(Riyal::SIGN, false);
        $this->get(route('projects.team', $other))->assertOk()->assertSee('لا توجد عقود خدمات في هذا المشروع بعد.');
        $this->on($this->ceo)->get(route('engagements.index'))->assertOk()->assertSee('منى التجريبية')->assertSee('منصة تجريبية')->assertSee('العدد: 3')->assertDontSee('2,000');
    }

    public function test_an_incomplete_draft_is_saved_and_says_what_is_missing(): void
    {
        $this->on($this->pm)->get(route('engagements.create', $this->project))->assertOk()
            ->assertSee('اليوم 10')->assertSee('لا تُرفع صورة الهوية أو الإقامة.')->assertSee('هل يشمل العقد التشغيل والدعم الفني بعد التنفيذ؟')
            // مبالغ المشروع مع العميل لا تظهر في عقد الخدمات.
            ->assertDontSee('24,000')->assertDontSee('24000')->assertDontSee('ما يلزم قبل الإرسال');
        $form = $this->form(['name' => 'سامي التجريبي', 'id_number' => '', 'id_checked' => '', 'starts_on' => '', 'then' => 'save']);
        $this->post(route('engagements.store', $this->project), $form)->assertSessionHasNoErrors()->assertSessionHas('notice', 'تم حفظ المسودة.')
            ->assertRedirect(route('engagements.edit', Engagement::sole()->id));
        $engagement = Engagement::sole();
        $page = $this->get(route('engagements.edit', $engagement))->assertOk()->assertSee('value="سامي التجريبي"', false)->assertSee('value="500.50"', false);
        $page->assertSeeInOrder(['ما يلزم قبل الإرسال', 'href="#f-id_number"', 'رقم الهوية أو الإقامة', 'href="#f-proof"', 'href="#f-starts_on"'], false);
        $page->assertSee('id="f-id_number"', false)->assertSee('id="f-proof"', false)->assertSee('id="f-starts_on"', false);
        $this->post(route('engagements.send', $engagement), ['step' => 'draft'])->assertSessionHas('error');
        $this->assertSame('draft', $engagement->fresh()->step);

        $this->post(route('engagements.update', $engagement), $this->form(['step' => 'draft', 'then' => 'preview', 'proof' => $this->proofFile()]))
            ->assertSessionHasNoErrors()->assertRedirect(route('engagements.show', $engagement->id));
        $this->get(route('engagements.edit', $engagement))->assertSee('اكتملت بيانات العقد.')->assertSee('إثبات.pdf');
        $this->post(route('engagements.send', $engagement), ['step' => 'draft'])->assertSessionHas('notice', 'تم إرسال العقد إلى المدير التنفيذي.');
        $this->assertSame('ceo', $engagement->fresh()->step);
    }

    public function test_an_error_keeps_everything_that_was_typed(): void
    {
        $form = $this->form([
            'party' => 'company', 'name' => 'منشأة تجريبية', 'id_number' => '7000000000', 'rep_name' => 'هدى التجريبية', 'phone' => 'abc', 'days' => '0', 'given' => "بند أول\nبند ثان",
            'services' => [['name' => 'خدمة مضافة', 'about' => 'شرحها']], 'tasks' => [(string) $this->task('T02')->id], 'terms' => ['pay' => '7 أيام عمل'], 'starts_on' => '2027-02-01',
            'proof' => $this->proofFile(),
        ]);
        $form['payments'][1]['amount'] = '12.345';
        $page = $this->rejected($form);
        $this->assertSame(0, Engagement::count());
        // رسالة أعلى الصفحة عن أول حقل فيها، لا عن أول قاعدة فُحصت.
        $this->assertSame('يُكتب رقم الجوال بالأرقام، ويمكن أن تسبقه علامة +.', $page->viewData('errors')->first());
        $page->assertSee('يُكتب رقم الجوال بالأرقام')->assertSee('تُكتب القيمة بالأرقام')->assertSee('لم يُحفظ الملف المختار بسبب خطأ في حقل آخر.');

        foreach (['منشأة تجريبية', '7000000000', 'هدى التجريبية', 'abc', '12.345', '499.50', '7 أيام عمل', '2027-02-01'] as $typed) {
            $page->assertSee('value="'.$typed.'"', false);
        }

        $page->assertSee("بند أول\nبند ثان")->assertSee('خدمة مضافة')->assertSee('شرحها')->assertSee('value="company" checked', false);
        $page->assertSee('name="tasks[]" value="'.$this->task('T02')->id.'" checked', false)->assertDontSee('name="tasks[]" value="'.$this->task('T01')->id.'" checked', false);
        $this->assertMatchesRegularExpression('/id="f-payments-1-amount"[^>]*aria-invalid="true"/', $page->getContent());
        // فتح الصفحة من جديد يعيد النموذج إلى اقتراحه.
        $this->get(route('engagements.create', $this->project))->assertDontSee('منشأة تجريبية')->assertDontSee('لم يُحفظ الملف المختار');
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('wrongFields')]
    public function test_a_wrong_field_is_named(array $changes, string $field, string $message): void
    {
        $this->on($this->pm)->post(route('engagements.store', $this->project), $changes + $this->form())
            ->assertSessionHasErrors([$field => __('engagements.server.invalid.'.$message)]);
        $this->assertSame(0, Engagement::count());
    }

    /** @return array<string, array{array<string, mixed>, string, string}> */
    public static function wrongFields(): array
    {
        return [
            'a mistyped identity number' => [['id_number' => '2000000007'], 'id_number', 'id_number'],
            'a company address' => [['email' => 'someone@wesalinnovation.sa'], 'email', 'email_company'],
            'the address of a client' => [['email' => 'owner@example.sa'], 'email', 'email_client'],
            'a broken address' => [['email' => 'sami'], 'email', 'email'],
            'a broken date' => [['starts_on' => '10/01/2027'], 'starts_on', 'date'],
            'too many days' => [['days' => '900'], 'days', 'days'],
            'support without a period' => [['support' => 'yes', 'support_months' => ''], 'support_months', 'support_months'],
            'a value that is not a number' => [['value' => 'ألف'], 'value', 'amount'],
            'a value that differs from edited amounts' => [['value' => '9000'], 'value', 'value'],
        ];
    }

    public function test_a_symbol_the_contract_cannot_print_is_named_beside_its_list(): void
    {
        $page = $this->rejected($this->form(['given' => "بند\nبند 😀"]))->assertSee(__('engagements.server.invalid.characters'));
        $this->assertMatchesRegularExpression('/id="f-given"[^>]*aria-invalid="true"/', $page->getContent());
    }

    /**
     * النموذج كما يعود بعد خطأ في حقل.
     *
     * @param  array<string, mixed>  $form
     */
    private function rejected(array $form): TestResponse
    {
        return $this->on($this->pm)->from(route('engagements.create', $this->project))->followingRedirects()
            ->post(route('engagements.store', $this->project), $form)->assertOk();
    }

    public function test_the_value_is_split_over_empty_payments_without_a_script(): void
    {
        $form = $this->form(['value' => '10,000']);
        $form['payments'] = array_map(fn (array $row): array => ['amount' => ''] + $row, $form['payments']);
        $this->on($this->pm)->post(route('engagements.store', $this->project), $form)->assertSessionHasNoErrors();
        $engagement = Engagement::sole();
        $this->assertSame([150000, 500000, 350000], array_column($engagement->input['payments'], 'amount'));
        $this->get(route('engagements.edit', $engagement))->assertSee('id="f-value" name="value"', false)->assertSee('value="10000"', false)->assertSee('<span data-total>10,000</span>', false);
    }

    public function test_only_the_tasks_of_this_project_enter_the_contract(): void
    {
        $other = $this->newProject('OTHEROFF');
        $foreign = $other->tasks()->firstOrFail();
        $foreign->update(['name' => 'مهمة مشروع آخر']);
        $this->on($this->pm)->get(route('engagements.create', $this->project))->assertDontSee('مهمة مشروع آخر');
        $this->post(route('engagements.store', $this->project), $this->form(['tasks' => [(string) $foreign->id, (string) $this->task('T01')->id, 'x']]))->assertSessionHasNoErrors();
        $this->assertSame([$this->task('T01')->id], Engagement::sole()->input['tasks']);

        // مدير مشروع آخر لا يعرف بهذا المشروع ولا بعقوده.
        $stranger = $this->staff('second@wesalinnovation.sa');
        $other->update(['manager_id' => $stranger->id]);
        $this->on($stranger)->get(route('projects.team', $other))->assertOk();
        $this->get(route('projects.team', $this->project))->assertNotFound();
        $this->post(route('engagements.store', $this->project), $this->form())->assertNotFound();
        $this->get(route('engagements.edit', Engagement::sole()))->assertNotFound();
        $this->post(route('engagements.cancel', Engagement::sole()), ['reason' => 'سبب'])->assertNotFound();
    }

    #[DataProvider('files')]
    public function test_the_proof_accepts_only_a_document_or_a_picture(string $name, string $content, bool $accepted): void
    {
        // ملف حقيقي لا مزيف: نوعه يُقرأ من محتواه، لا من اسمه.
        $path = tempnam(sys_get_temp_dir(), 'proof');
        file_put_contents($path, $content === 'big' ? '%PDF-1.4'.str_repeat("\n0", 10485760) : $content);
        $file = new UploadedFile($path, $name, null, null, true);
        $answer = $this->on($this->pm)->post(route('engagements.store', $this->project), $this->form(['proof' => $file]));

        if (! $accepted) {
            $answer->assertSessionHasErrors(['proof' => __('engagements.server.invalid.proof')])->assertSessionMissing('proof_again');
            $this->assertSame([], Storage::disk('local')->allFiles('engagements'));

            return;
        }

        $answer->assertSessionHasNoErrors();
        $engagement = Engagement::sole();
        // الاسم الأصلي للعرض وحده، ولا يصل إلى القرص.
        $this->assertMatchesRegularExpression('~^engagements/'.$this->project->id.'/proofs/[A-Za-z0-9]{40}$~', $engagement->proof_path);
        $this->get(route('engagements.proof', $engagement))->assertOk()->assertDownload($name);
        $this->on($this->owner)->get(route('engagements.proof', $engagement))->assertNotFound();
    }

    /** @return array<string, array{string, string, bool}> */
    public static function files(): array
    {
        $pdf = "%PDF-1.4\nproof of a sample person";
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $jpg = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9";

        return [
            'pdf' => ['proof.pdf', $pdf, true],
            'capital letters' => ['PROOF.PDF', $pdf, true],
            'png' => ['proof.png', $png, true],
            'jpg' => ['proof.jpg', $jpg, true],
            'jpeg' => ['proof.jpeg', $jpg, true],
            'page' => ['proof.html', '<!doctype html><script>alert(1)</script>', false],
            'page named pdf' => ['proof.pdf', '<!doctype html><script>alert(1)</script>', false],
            'pdf named php' => ['proof.php', $pdf, false],
            'drawing' => ['proof.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>', false],
            'archive' => ['proof.zip', "PK\x03\x04", false],
            'too big' => ['proof.pdf', 'big', false],
        ];
    }

    public function test_the_language_of_the_contract_changes_without_a_script(): void
    {
        $this->on($this->pm)->post(route('engagements.store', $this->project), ['locale' => 'en', 'given' => 'نص كتبه المستخدم'] + $this->form())->assertSessionHasNoErrors();
        $input = Engagement::sole()->input;
        $this->assertSame('Software development', $input['service']);
        $this->assertSame('Day 10', $input['deliverables'][0]['due']);
        $this->assertSame(['نص كتبه المستخدم'], $input['given']);
    }

    public function test_a_form_left_open_does_not_change_a_sent_contract(): void
    {
        $engagement = $this->reached('ceo');
        $show = route('engagements.show', $engagement->id);
        $this->on($this->pm)->get(route('engagements.edit', $engagement))->assertRedirect($show)->assertSessionHas('error', __('engagements.server.stale'));
        $this->post(route('engagements.update', $engagement), $this->form(['name' => 'اسم آخر', 'step' => 'draft']))->assertRedirect($show);
        $this->post(route('engagements.send', $engagement), ['step' => 'draft'])->assertRedirect($show)->assertSessionHas('error');
        $this->assertSame('سامي التجريبي', $engagement->fresh()->name);

        // عاد العقد: النموذج مفتوح، وفوقه سبب الإعادة.
        EngagementFlow::return($engagement, $this->ceo, [], 'معيار الاعتماد غير واضح');
        $this->get(route('engagements.edit', $engagement))->assertOk()->assertSee('أُعيد العقد للتعديل. الملاحظة:')->assertSee('معيار الاعتماد غير واضح');
    }

    public function test_the_dates_after_signing_need_a_reason_and_a_right_day(): void
    {
        $support = $this->reached('done', $this->newEngagement($this->support()));
        $delivery = $this->reached('done');
        $this->travelTo(now()->parse('2027-02-20 10:00', 'Asia/Riyadh'));
        $this->on($this->pm);
        $say = fn (string $route, Engagement $engagement, array $data): TestResponse => $this->post(route('engagements.'.$route, $engagement), $data);

        $say('launch', $support, ['launched_on' => 'غدًا'])->assertSessionHasErrors(['launched_on' => 'التاريخ غير صحيح.']);
        $say('launch', $support, ['launched_on' => '2027-03-01'])->assertSessionHas('error', __('engagements.server.refused.launch_date'));
        $say('launch', $support, ['launched_on' => '2027-02-18'])->assertSessionHas('notice', 'تم حفظ تاريخ الإطلاق، وبه تحدد تاريخ النهاية.');
        $this->assertSame('2028-02-18', $support->fresh()->ends_on->toDateString());

        $say('extend', $delivery, ['ends_on' => '2027-03-15'])->assertSessionHasErrors(['reason' => __('engagements.server.refused.note')]);
        $say('extend', $delivery, ['ends_on' => '2027-01-15', 'reason' => 'تأخر رد العميل'])->assertSessionHas('error', __('engagements.server.refused.extend_date'));
        $say('extend', $delivery, ['ends_on' => '2027-03-15', 'reason' => 'تأخر رد العميل'])->assertSessionHas('notice');
        $this->assertSame('2027-03-15', $delivery->fresh()->ends_on->toDateString());
        // عقد التنفيذ لا إطلاق له، وعقد الدعم لا يُمدد من هنا.
        $say('launch', $delivery, ['launched_on' => '2027-02-18'])->assertForbidden();
        $say('extend', $support, ['ends_on' => '2029-01-01', 'reason' => 'سبب'])->assertForbidden();

        $say('end', $delivery, ['reason' => ' '])->assertSessionHasErrors('reason');
        $say('end', $delivery, ['reason' => 'لم تُسلَّم المخرجات'])->assertSessionHas('notice', 'تم إنهاء العقد.');
        $say('extend', $delivery, ['ends_on' => '2027-04-15', 'reason' => 'سبب'])->assertSessionHas('error', __('engagements.server.stale'));
        $draft = $this->newEngagement(['email' => 'other@provider.example']);
        $say('cancel', $draft, ['reason' => 'تغيّر النطاق', 'step' => 'draft'])->assertSessionHas('notice', 'تم إلغاء العقد.');
        $this->assertSame('cancelled', $draft->fresh()->step);
    }

    public function test_the_contract_file_follows_the_state_of_the_contract(): void
    {
        $engagement = $this->newEngagement();
        $draft = $this->on($this->pm)->get(route('engagements.pdf', $engagement))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $draft->streamedContent());
        $signed = $this->reached('done', $engagement);
        $copy = $this->get(route('engagements.pdf', $signed))->assertOk()->streamedContent();
        $this->assertSame($signed->signed_hash, hash('sha256', $copy));
        Storage::disk('local')->put($signed->signed_path, 'changed');
        $this->get(route('engagements.pdf', $signed))->assertNotFound();
    }

    public function test_the_screens_read_in_english_without_an_arabic_letter(): void
    {
        $this->pm->forceFill(['name_en' => 'Noura Sample'])->save();
        $this->english(route('projects.team', $this->project), 'empty team');
        $this->english(route('engagements.create', $this->project), 'new');
        $draft = $this->newEngagement(['email' => 'mona@provider.example'], 'en', false);
        $this->reached('person', $this->newEngagement([], 'en'));
        $this->english(route('engagements.edit', $draft), 'edit');
        $this->english(route('projects.team', $this->project), 'team');
        $this->english(route('engagements.index'), 'index', $this->ceo);

        // أخطاء النموذج نفسها بالإنجليزية.
        $wrong = $this->withUnencryptedCookie(SetLocale::COOKIE, 'en')->rejected($this->form(['name' => 'Sami Sample', 'phone' => 'abc', 'days' => '0', 'id_number' => '1', 'proof' => $this->proofFile()], 'en'));
        $this->latin($wrong->assertSee('The chosen file was not saved')->assertSee('aria-invalid="true"', false)->getContent(), 'errors');
    }

    /** ما يُكتب في نص الصفحة وفي تلميحاتها وحقولها، عدا الشعار واسم اللغة الأخرى. والقالب المخفي نص يظهر عند إضافة صف. */
    private function english(string $url, string $key, ?User $user = null): void
    {
        $this->latin($this->on($user ?? $this->pm)->withUnencryptedCookie(SetLocale::COOKIE, 'en')->get($url)->assertOk()->getContent(), $key);
    }

    private function latin(string $html, string $key): void
    {
        $html = preg_replace(['~<a[^>]*href="[^"]*language/ar".*?</a>~s', '~<svg.*?</svg>~s', '~<script(?! type="application/json").*?</script>~s'], '', $html);
        // أسماء المقدمين في الاختبار بالعربية، ويُكتب الاسم في خانته كما هو.
        $html = str_replace('value="سامي التجريبي"', '', $html);
        $this->assertSame('', implode(' ', array_slice(preg_match_all('/[^<>"\n]*\p{Arabic}[^<>"\n]*/u', $html, $found) ? $found[0] : [], 0, 5)), $key);
    }

    public function test_leaving_the_form_speaks_of_the_draft_not_of_clauses(): void
    {
        $this->on($this->pm)->get(route('engagements.create', $this->project))->assertOk()->assertSee(__('engagements.ui.form.leave_about'))->assertDontSee('حذف بند');
    }

    public function test_the_form_carries_no_amount_of_the_client_and_no_court(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $page = $this->on($this->pm)->withUnencryptedCookie(SetLocale::COOKIE, $locale)->get(route('engagements.create', $this->project))->getContent();
            $this->assertDoesNotMatchRegularExpression('/محكمة|محاكم|ضمان|راتب|دوام|court|warranty|salary/iu', strip_tags($page));
            $this->assertStringNotContainsString('24,000', $page);
        }

        $this->assertSame('no', EngagementInput::form($this->project)['support']);
    }
}
