<?php

namespace Tests\Feature\Engagements;

use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Mail\EngagementCodeMail;
use App\Mail\EngagementMail;
use App\Mail\InvitationMail;
use App\Models\Notice;
use App\Models\User;
use App\Support\Engagements\EngagementAccess;
use App\Support\Engagements\EngagementDrafts;
use App\Support\Engagements\EngagementFlow;
use App\Support\Engagements\EngagementMails;
use App\Support\Engagements\EngagementMoved;
use App\Support\Notices\Notices;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/** من يصله ماذا ومتى، ونص الرسائل بالعربية والإنجليزية. اليوم الأول الأحد 3 يناير 2027. */
class EngagementMailsTest extends EngagementTestCase
{
    /** كل مفاتيح الرسائل. */
    private const KEYS = ['legal', 'ceo', 'vacant', 'returned', 'sign', 'signed', 'copy', 'cancelled', 'ending', 'ending_person', 'extended', 'ended', 'r_draft', 'r_legal', 'r_ceo', 'r_sign', 'late'];

    public function test_each_step_reaches_the_one_it_waits_for(): void
    {
        $this->withLegal();
        $engagement = $this->newEngagement();
        $this->assertSame([], $this->mailed());
        $engagement = $this->reached('legal', $engagement);
        $this->assertSame(['legal lawyer@wesalinnovation.sa'], $this->mailed());
        $engagement = $this->reached('ceo', $engagement);
        $this->assertSame(['ceo ceo@wesalinnovation.sa'], $this->mailed());
        $engagement = EngagementFlow::return($engagement, $this->ceo, [], 'المواعيد قصيرة');
        $this->assertSame(['returned pm@wesalinnovation.sa'], $this->mailed());
        Mail::sent(EngagementMail::class)->last()->assertSeeInHtml('المواعيد قصيرة');
        $engagement = $this->reached('person', $engagement);
        $this->assertSame(['legal lawyer@wesalinnovation.sa', 'ceo ceo@wesalinnovation.sa', 'sign '.self::PERSON], $this->mailed());
        $this->reached('done', $engagement);
        $this->assertSame(['signed pm@wesalinnovation.sa', 'copy '.self::PERSON], $this->mailed());
    }

    public function test_a_vacant_ceo_role_is_told_to_the_admin(): void
    {
        $admin = $this->admin();
        $this->vacate(PortalSystem::Management);
        $this->reached('ceo');
        $this->assertSame(['vacant '.$admin->email], $this->mailed());
    }

    public function test_the_first_mail_activates_the_account_and_is_never_copied(): void
    {
        config(['portal.copy_to' => 'copy@wesalinnovation.sa']);
        $engagement = $this->reached('person');
        $this->mailed();
        $mail = Mail::sent(EngagementMail::class)->firstWhere('key', 'sign');
        $this->assertSame([], $mail->cc);
        $this->assertStringContainsString('/activate/', $mail->activation);
        $mail->assertSeeInHtml('تفعيل الحساب')->assertSeeInHtml(self::PERSON);
        $this->assertSame('copy@wesalinnovation.sa', Mail::sent(EngagementMail::class)->firstWhere('key', 'ceo')->cc[0]['address']);
        $this->assertSame(0, Mail::sent(InvitationMail::class)->count());
        // لا إشعار لمن لم يفعّل حسابه، ولا يُحفظ رابط التفعيل في أي إشعار.
        $this->assertSame(0, Notice::where('user_id', $engagement->user_id)->count());
        $this->get($mail->activation)->assertOk();

        $second = EngagementMails::mail($engagement, 'r_sign', User::find($engagement->user_id));
        $this->assertNotSame($mail->activation, $second->activation);
        $this->get($mail->activation)->assertOk();
        $this->travel(73)->hours();
        $this->get($mail->activation)->assertDontSee('name="password"', false);
    }

    public function test_the_signed_copy_carries_the_file_and_is_never_copied(): void
    {
        config(['portal.copy_to' => 'copy@wesalinnovation.sa']);
        $engagement = $this->reached('done');
        $this->mailed();
        $mails = Mail::sent(EngagementMail::class);
        $copy = $mails->firstWhere('key', 'copy');
        $this->assertSame([], $copy->cc);
        $this->assertCount(1, $copy->attachments());
        $this->assertSame('عقد الخدمات الموقّع WI-S-2027-0001.pdf', $copy->attachments()[0]->as);
        $this->assertCount(0, $mails->firstWhere('key', 'signed')->attachments());
        // ملف مفقود لا يمنع الرسالة.
        Storage::disk('local')->delete($engagement->signed_path);
        $this->assertCount(0, $copy->attachments());
    }

    public function test_cancelling_tells_the_person_only_if_it_had_reached_him(): void
    {
        $engagement = $this->reached('ceo');
        $this->mailed();
        EngagementFlow::cancel($engagement, $this->pm, [], 'سبب داخلي');
        $this->assertSame([], $this->mailed());

        $engagement = $this->reached('person', $this->newEngagement());
        $this->mailed();
        $link = Mail::sent(EngagementMail::class)->last()->activation;
        EngagementFlow::cancel($engagement, $this->pm, [], 'سبب داخلي');
        $this->assertSame(['cancelled '.self::PERSON], $this->mailed());
        $mail = Mail::sent(EngagementMail::class)->last();
        $mail->assertDontSeeInHtml('سبب داخلي')->assertSeeInHtml('0500000000')->assertDontSeeInHtml('فتح العقد');
        // حساب لم يُفعّل لعقد أُلغي: رابطه لا يفتح.
        $this->get($link)->assertDontSee('name="password"', false);
    }

    public function test_ending_early_tells_the_person_once_and_never_the_reason(): void
    {
        $engagement = $this->reached('done');
        $this->person()->update(['locale' => 'en']);
        $this->mailed();
        $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00', 'Asia/Riyadh'));

        $engagement = EngagementFlow::end($engagement, $this->pm, 'سبب داخلي');
        $this->assertSame(['ended '.self::PERSON], $this->mailed());
        $mail = Mail::sent(EngagementMail::class)->last();
        $this->assertSame('en', $mail->locale);
        $mail->assertSeeInHtml('was ended early')->assertSeeInHtml('0500000000')->assertDontSeeInHtml('سبب داخلي');
        $this->assertDoesNotMatchRegularExpression('/سبب داخلي|\p{Arabic}/u', strip_tags($mail->render()));
        // النهاية تتم مرة واحدة، فلا تُعاد الرسالة.
        $this->expectException(EngagementMoved::class);
        try {
            EngagementFlow::end($engagement, $this->pm, 'مرة أخرى');
        } finally {
            $this->assertSame([], $this->mailed());
            $this->assertSame(1, Notice::where('user_id', $engagement->user_id)->where('title_en', 'like', '%ended early%')->count());
        }
    }

    public function test_a_contract_that_runs_out_is_not_told_as_ended_early(): void
    {
        $this->reached('done');
        $this->mailed();

        $this->assertSame(['ending pm@wesalinnovation.sa', 'ending_person '.self::PERSON], $this->remindOn('2027-02-15'));
        $this->assertSame([], $this->remindOn('2027-02-25'));
        $this->assertSame(0, Mail::sent(EngagementMail::class)->where('key', 'ended')->count());
    }

    public function test_a_suspended_person_is_not_told_about_the_end(): void
    {
        $engagement = $this->reached('done');
        $this->mailed();
        $this->person()->update(['status' => UserStatus::Suspended]);

        EngagementFlow::end($engagement, $this->pm, 'سبب داخلي');
        $this->assertSame([], $this->mailed());
    }

    public function test_the_texts_in_both_languages(): void
    {
        $engagement = $this->reached('person');
        EngagementFlow::return($engagement, $this->person(), [], 'Note text');
        $delivery = $this->reached('done', $engagement->fresh());
        $support = $this->reached('done', $this->newEngagement($this->support()));

        foreach ([['ar', $delivery], ['ar', $support], ['en', $delivery], ['en', $support]] as [$locale, $engagement]) {
            app()->setLocale($locale);
            $code = new EngagementCodeMail('123456', $engagement);

            foreach (self::KEYS as $key) {
                $to = in_array($key, ['sign', 'copy', 'cancelled', 'ending_person', 'extended', 'ended', 'r_sign'], true) ? $this->person() : $this->pm;
                $mail = EngagementMails::mail($engagement, $key, $to);
                $this->checkMail($mail, $locale, $key);
                // عقد التنفيذ وحده لا يُذكر معه إطلاق ولا دعم.
                $engagement->hasSupport() || $this->assertDoesNotMatchRegularExpression('/الإطلاق|الدعم|launch|support/iu', strip_tags($mail->render()), $key);
            }

            $this->checkMail($code, $locale, 'code');
        }

        $this->assertFalse($code->copied());
    }

    private function checkMail(Mailable $mail, string $locale, string $key): void
    {
        $html = $mail->render();
        $text = preg_replace('~https?://\S+~', '', html_entity_decode(strip_tags(preg_replace('~<(style|title|head).*?</\1>~s', '', $html))));
        $subject = $mail->envelope()->subject;
        $this->assertStringNotContainsString('engagement', $text, $key);
        $this->assertDoesNotMatchRegularExpression('/[—–]|:[a-z_]+\b|2,000|1,000/u', $text.$subject, $key);
        $this->assertStringContainsString($locale === 'ar' ? 'منصة تجريبية' : 'Sample platform', $subject);
        $locale === 'en' && $this->assertNoArabic($html.$subject, $key);
        // المتن لا يعيد العنوان.
        $this->assertLessThanOrEqual(1, substr_count($text, rtrim($subject, '.')), $key);
    }

    public function test_notices_open_the_right_page_and_stay(): void
    {
        $engagement = $this->reached('person');
        $this->mailed();
        $notice = Notice::where('user_id', $this->ceo->id)->sole();
        $this->assertSame(["/engagements/{$engagement->id}", $this->project->id], [parse_url($notice->path, PHP_URL_PATH), $notice->project_id]);

        $person = $this->person();
        EngagementMails::entered($engagement->fresh(), $this->ceo);
        $this->mailed();
        $this->assertNull(Notice::where('user_id', $person->id)->sole()->project_id);
        Notices::trim($person);
        $this->assertSame(1, Notice::where('user_id', $person->id)->count());
    }

    public function test_reminders_follow_the_step(): void
    {
        $this->newEngagement();
        $this->assertSame([], $this->remindOn('2027-01-04'), 'An unsent draft is its owner business');

        $engagement = $this->reached('ceo');
        $this->mailed();
        $this->assertSame([], $this->remindOn('2027-01-04'));
        $this->assertSame(['r_ceo ceo@wesalinnovation.sa'], $this->remindOn('2027-01-05'));
        $this->assertSame([], $this->remindOn('2027-01-05'));
        $this->assertSame(['r_ceo ceo@wesalinnovation.sa'], $this->remindOn('2027-01-06'));
        $this->assertSame(['r_ceo ceo@wesalinnovation.sa'], $this->remindOn('2027-01-07'));
        // الجمعة والسبت إجازة. وبعد ثلاثة تذكيرات يعرف مدير المشروع، مرة واحدة.
        $this->assertSame([], $this->remindOn('2027-01-08'));
        $this->assertSame(['r_ceo ceo@wesalinnovation.sa', 'late pm@wesalinnovation.sa'], $this->remindOn('2027-01-10'));
        $this->assertSame(['r_ceo ceo@wesalinnovation.sa'], $this->remindOn('2027-01-11'));

        $engagement = $this->reached('person', $engagement->fresh());
        $this->mailed();
        $this->assertSame([], $this->remindOn('2027-01-12'));
        $this->assertSame(['r_sign '.self::PERSON], $this->remindOn('2027-01-13'));
        $this->assertNotNull(Mail::sent(EngagementMail::class)->last()->activation);

        EngagementFlow::return($engagement, $this->person(), [], 'ملاحظة');
        $this->mailed();
        $this->assertSame(['r_draft pm@wesalinnovation.sa'], $this->remindOn('2027-01-14'));
    }

    public function test_a_delivery_contract_is_told_once_three_working_days_before_the_end(): void
    {
        $engagement = $this->reached('done');
        $this->mailed();
        $both = ['ending pm@wesalinnovation.sa', 'ending_person '.self::PERSON];
        $told = fn (string ...$days): array => array_map($this->remindOn(...), $days);
        // ينتهي الخميس 18 فبراير، وقبله بثلاثة أيام عمل الاثنين 15.
        $this->assertSame([[], $both, [], []], $told('2027-02-14', '2027-02-15', '2027-02-16', '2027-02-18'));

        EngagementFlow::extend($engagement->fresh(), $this->pm, CarbonImmutable::parse('2027-03-04'), 'سبب داخلي');
        $this->assertSame(['extended '.self::PERSON], $this->mailed());
        Mail::sent(EngagementMail::class)->last()->assertSeeInHtml('4 مارس 2027')->assertDontSeeInHtml('سبب داخلي');
        $this->assertSame([[], $both, []], $told('2027-02-28', '2027-03-01', '2027-03-02'));
    }

    public function test_the_end_is_told_twice_before_it_comes(): void
    {
        $engagement = $this->reached('done', $this->newEngagement($this->support()));
        $this->mailed();
        $end = $engagement->ends_on;
        $both = ['ending pm@wesalinnovation.sa', 'ending_person '.self::PERSON];
        $on = function (int $before) use (&$end): array {
            return $this->remindOn($end->subDays($before)->toDateString());
        };
        $this->assertSame([[], $both, [], $both, [], []], [$on(31), $on(30), $on(29), $on(7), $on(6), $on(0)]);
        Mail::sent(EngagementMail::class)->last()->assertSeeInHtml('7 أيام');

        // إطلاق سُجّل متأخرًا يمد العقد، فيُنبَّه إلى نهايته الجديدة.
        $engagement = EngagementFlow::launch($engagement->fresh(), $this->pm, $end->subDays(10));
        $end = $engagement->ends_on;
        $this->assertSame([[], $both], [$on(31), $on(30)]);
    }

    public function test_the_account_closes_seven_days_after_the_end(): void
    {
        $engagement = $this->reached('done');
        $person = $this->person();
        $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00', 'Asia/Riyadh'));
        EngagementFlow::end($engagement, $this->pm, 'سبب');
        $status = function (string $day) use ($person): UserStatus {
            $this->remindOn($day);

            return $person->refresh()->status;
        };
        $this->assertSame([UserStatus::Active, UserStatus::Suspended], [$status('2027-01-27'), $status('2027-01-28')]);

        // عقد جديد يصل إليه يعيد حسابه كما كان.
        $this->reached('person', $this->newEngagement(['starts_on' => '2027-02-01']));
        $this->assertSame(UserStatus::Active, $person->refresh()->status);
    }

    public function test_an_expired_contract_closes_the_project_then_the_account(): void
    {
        $engagement = $this->reached('done', $this->newEngagement($this->support()));
        $person = $this->person();
        $member = $this->project->members()->where('user_id', $person->id)->sole();
        $end = $engagement->ends_on;

        $this->remindOn($end->toDateString());
        $this->assertNull($member->refresh()->stopped_at);
        $this->remindOn($end->addDay()->toDateString());
        $this->assertNotNull($member->refresh()->stopped_at);
        $this->remindOn($end->addDays(7)->toDateString());
        $this->assertSame(UserStatus::Active, $person->refresh()->status);
        $this->remindOn($end->addDays(8)->toDateString());
        $this->assertSame(UserStatus::Suspended, $person->refresh()->status);

        $late = EngagementFlow::launch($engagement->fresh(), $this->pm, CarbonImmutable::parse('2027-06-01'));
        $this->assertSame([UserStatus::Active, null], [$person->refresh()->status, $member->refresh()->stopped_at]);
        $this->assertSame('2028-06-01', $late->ends_on->toDateString());
    }

    public function test_a_corrected_email_closes_the_first_account(): void
    {
        $engagement = $this->reached('person');
        $this->mailed();
        $link = Mail::sent(EngagementMail::class)->last()->activation;
        $wrong = User::where('email', self::PERSON)->sole();
        $engagement = EngagementFlow::cancel($engagement, $this->pm, [], 'سبب');
        $this->assertSame([], EngagementMails::mail($engagement, 'cancelled', $wrong)->attachments());

        $engagement = $this->reached('person', $this->newEngagement());
        $engagement = EngagementFlow::return($engagement, $this->person(), [], 'ملاحظة');
        $engagement = EngagementDrafts::update($engagement, $this->pm, $this->read($this->form(['email' => 'right@provider.example'])));
        $this->assertNull($engagement->user_id);
        $engagement = $this->reached('person', $engagement);
        $this->assertSame(['right@provider.example', []], [$engagement->user->email, EngagementAccess::capacities($wrong->fresh(), $engagement)]);
        $this->get($link)->assertDontSee('name="password"', false);
    }

    public function test_an_email_that_became_a_client_account_stops_the_signature(): void
    {
        $engagement = $this->reached('ceo');
        $this->client(self::PERSON);
        $refusal = $this->refused('email_client', fn () => $this->signBy($this->ceo, $engagement));
        $this->assertStringContainsString('عميل', $refusal->text());
        $this->assertSame(['ceo', 0], [$engagement->fresh()->step, $engagement->signatures()->count()]);
    }

    public function test_the_client_sees_nothing_of_it(): void
    {
        $this->reached('done');

        foreach (['ar', 'en'] as $locale) {
            $this->owner->forceFill(['locale' => $locale])->save();
            $page = $this->on($this->owner)->get(route('projects.show', $this->project))->assertOk()->getContent();

            foreach (['سامي', 'Sami', 'WI-S-', 'عقد خدمات', 'engagement', 'services contract'] as $word) {
                $this->assertStringNotContainsString($word, $page);
            }
        }
    }

    public function test_the_daily_job_is_scheduled(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('portal:engagement-reminders')->assertSuccessful();
    }

    /**
     * ما أُرسل منذ آخر سؤال: المفتاح والمستلم.
     *
     * @return list<string>
     */
    private function mailed(): array
    {
        static $seen = [];
        app(DeferredCallbackCollection::class)->invoke();
        $all = Mail::sent(EngagementMail::class)->map(fn (EngagementMail $mail): string => $mail->key.' '.$mail->to[0]['address'])->values()->all();
        $new = array_slice($all, $seen[spl_object_id($this)] ?? 0);
        $seen[spl_object_id($this)] = count($all);

        return $new;
    }

    /**
     * @return list<string>
     */
    private function remindOn(string $day): array
    {
        $this->travelTo(CarbonImmutable::parse($day.' 10:05', 'Asia/Riyadh'));
        $this->artisan('portal:engagement-reminders')->assertSuccessful();

        return $this->mailed();
    }
}
