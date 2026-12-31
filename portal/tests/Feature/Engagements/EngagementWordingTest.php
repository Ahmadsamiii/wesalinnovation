<?php

namespace Tests\Feature\Engagements;

use App\Enums\Gender;
use App\Mail\EngagementMail;
use App\Models\Notice;
use App\Models\ProjectMember;
use App\Models\User;
use App\Support\Engagements\EngagementFacts;
use App\Support\Engagements\EngagementFlow;
use App\Support\Engagements\EngagementMails;
use App\Support\Engagements\EngagementTasks;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Mail;

/** ما يُقرأ في الصفحات والرسائل: صيغة صاحب المنصب، واسم صاحب الحساب، وعقد مَن هو، واسم واحد لكل فعل. */
class EngagementWordingTest extends EngagementTestCase
{
    private const COMPANY = ['party' => 'company', 'name' => 'شركة نموذجية للحلول', 'name_en' => 'Model Solutions Company', 'rep_name' => 'خالد التجريبي', 'rep_title' => 'المدير العام'];

    public function test_the_ceo_title_fits_a_woman_in_every_place(): void
    {
        $this->ceo->forceFill(['gender' => Gender::Female])->save();
        $draft = $this->newEngagement();
        $this->on($this->pm)->post(route('engagements.send', $draft), ['step' => 'draft', 'version' => ''])->assertSessionHas('notice', 'تم إرسال العقد إلى المديرة التنفيذية.');
        $engagement = $draft->fresh();
        $texts = [
            EngagementFacts::waiting($engagement), collect(EngagementFacts::track($engagement))->firstWhere('key', 'ceo')['label'], EngagementTasks::for($this->ceo)->sole()['title'],
            $this->on($this->pm)->get(route('engagements.show', $engagement))->assertOk()->getContent(),
            EngagementMails::mail($engagement, 'late', $this->pm)->render(),
        ];

        foreach ($texts as $text) {
            $this->assertStringContainsString('موافقة المديرة التنفيذية والتوقيع', $text);
            $this->assertStringNotContainsString('المديرة التنفيذية وتوقيعه', $text);
        }
    }

    public function test_an_establishment_account_carries_the_name_of_its_representative(): void
    {
        $engagement = $this->reached('person', $this->newEngagement(self::COMPANY));
        $user = User::where('email', self::PERSON)->sole();
        $this->assertSame(['خالد التجريبي', null], [$user->name, $user->name_en]);
        $this->assertSame('شركة نموذجية للحلول', $engagement->displayName());
        $mail = EngagementMails::mail($engagement, 'sign', $user)->render();
        $this->assertStringContainsString('خالد', $mail);
        $this->assertStringNotContainsString('شركة نموذجية', $mail);

        $this->person();
        $this->on($user->fresh())->get(route('home'))->assertOk()->assertSee('خالد')->assertDontSee('مرحبًا شركة');
        $this->reached('done', $engagement);
        $this->assertSame('شركة نموذجية للحلول', ProjectMember::where('user_id', $user->id)->sole()->invited_name);
    }

    public function test_an_english_establishment_account_has_a_latin_name(): void
    {
        $form = ['name' => 'Model Solutions Company', 'rep_name' => 'Khaled Sample', 'rep_title' => 'General Manager'] + self::COMPANY;
        $this->reached('person', $this->newEngagement($form, 'en'));
        $user = User::where('email', self::PERSON)->sole();
        $this->assertSame(['Khaled Sample', 'Khaled Sample'], [$user->name, $user->name_en]);
    }

    public function test_the_staff_see_whose_contract_it_is(): void
    {
        $first = $this->reached('ceo');
        $this->reached('ceo', $this->newEngagement(['name' => 'ليلى التجريبية', 'email' => 'layla@provider.example']));
        $this->assertSame(['سامي التجريبي، منصة تجريبية', 'ليلى التجريبية، منصة تجريبية'], EngagementTasks::for($this->ceo)->pluck('project')->all());
        app(DeferredCallbackCollection::class)->invoke();
        $this->assertSame(['سامي التجريبي، منصة تجريبية', 'ليلى التجريبية، منصة تجريبية'], Notice::where('user_id', $this->ceo->id)->orderBy('id')->pluck('place')->all());

        EngagementFlow::return($first, $this->ceo, [], 'معيار الاعتماد غير واضح');
        app(DeferredCallbackCollection::class)->invoke();
        Mail::sent(EngagementMail::class)->last()->assertSeeInHtml('سامي التجريبي')->assertSeeInHtml('معيار الاعتماد غير واضح');

        // مقدم الخدمة يعرف اسمه، ويرى المشروع وحده.
        $engagement = $this->reached('person', $first->fresh());
        $person = $this->person();
        $this->assertSame('منصة تجريبية', EngagementTasks::for($person)->sole()['project']);
        $this->assertSame('منصة تجريبية', EngagementMails::mail($engagement, 'sign', $person)->notice()['place']);
    }

    public function test_moving_the_end_date_has_one_name(): void
    {
        $engagement = $this->reached('done');
        $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00', 'Asia/Riyadh'));
        $engagement = EngagementFlow::extend($engagement, $this->pm, CarbonImmutable::parse('2027-02-25'), 'تأخرت ملاحظات العميل');
        $this->assertSame('تم تأجيل تاريخ نهاية عقد خدمات منصة تجريبية.', EngagementMails::mail($engagement, 'extended', $this->person())->envelope()->subject);

        // «تمديد» في العقد اتفاق يوقّعه الطرفان، فلا يُسمى به تأجيل يسجله مدير المشروع.
        foreach (['ar' => 'تمديد', 'en' => 'extend'] as $locale => $word) {
            foreach (['engagements', 'engagement_mail'] as $file) {
                foreach (array_filter(Arr::dot(__($file, [], $locale)), is_string(...)) as $key => $text) {
                    $this->assertStringNotContainsStringIgnoringCase($word, $text, "$locale $file.$key");
                }
            }
        }
    }

    public function test_a_long_provider_name_fits_the_member_row(): void
    {
        $name = trim(str_repeat('مؤسسة نموذجية طويلة الاسم ', 5));
        $this->assertSame(129, mb_strlen($name));
        $engagement = $this->reached('done', $this->newEngagement(['name' => $name] + self::COMPANY));
        $this->assertSame($name, $engagement->name);
        // العمود 100 حرف، وقاعدة الاختبار لا ترفض الأطول.
        $this->assertSame(mb_substr($name, 0, 100), ProjectMember::where('user_id', $engagement->user_id)->sole()->invited_name);
    }
}
