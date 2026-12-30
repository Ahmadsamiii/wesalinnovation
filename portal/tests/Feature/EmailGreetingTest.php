<?php

namespace Tests\Feature;

use App\Enums\Gender;
use App\Enums\Honorific;
use App\Enums\LinkPurpose;
use App\Mail\LoginCodeMail;
use App\Mail\PasswordResetMail;
use App\Models\User;
use App\Support\AccountLinks;
use App\Support\Greeting;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** المخاطبة في الرسائل، وما يختاره المدعو عند التفعيل. */
class EmailGreetingTest extends TestCase
{
    use RefreshDatabase;

    private function person(array $changes = []): User
    {
        return User::factory()->create($changes + [
            'name' => 'سامر فهد', 'name_en' => 'Samer Fahd', 'gender' => Gender::Male, 'honorific' => Honorific::Engineer,
        ]);
    }

    public function test_the_morning_runs_from_midnight_to_noon_in_riyadh(): void
    {
        $user = $this->person();

        // الرياض تسبق التوقيت العالمي بثلاث ساعات.
        foreach (['2026-12-28 21:00' => 'morning', '2026-12-29 08:59' => 'morning', '2026-12-29 09:00' => 'evening', '2026-12-29 20:59' => 'evening'] as $utc => $part) {
            Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
            $this->assertSame(__('portal.mail.'.$part, ['name' => 'م. سامر']), Greeting::daily($user), $utc);
        }
    }

    public function test_titles_follow_gender_and_a_written_title_is_not_repeated(): void
    {
        $this->assertSame('سعادة م. سامر فهد،', Greeting::formal($this->person(['name' => 'م. سامر فهد'])));
        $this->assertSame('الشيخة نورة خالد،', Greeting::formal($this->person(['name' => 'نورة خالد', 'gender' => Gender::Female, 'honorific' => Honorific::Sheikh])));
        $this->assertSame('صاحب السمو الملكي الأمير فيصل حفظه الله،', Greeting::formal($this->person(['name' => 'الأمير فيصل', 'honorific' => Honorific::RoyalHighness])));
        $this->assertSame('معالي خالد سعد،', Greeting::formal($this->person(['name' => 'خالد سعد', 'honorific' => Honorific::Excellency])));
        $this->assertSame('سعادة أ. عبد الله سالم،', Greeting::formal($this->person(['name' => 'عبد الله سالم', 'honorific' => null])));
        $this->assertStringContainsString('أ. عبد الله،', Greeting::daily($this->person(['name' => 'عبد الله سالم', 'honorific' => null])));

        app()->setLocale('en');
        $this->assertSame('Dear Eng. Samer Fahd,', Greeting::formal($this->person()));
        $this->assertSame('Dear Sir,', Greeting::formal($this->person(['name_en' => null])));
        $this->assertSame('Your Highness Princess Sara,', Greeting::formal($this->person(['name_en' => 'Princess Sara', 'gender' => Gender::Female, 'honorific' => Honorific::Highness])));
    }

    public function test_an_email_reads_right_to_left_in_arabic_and_left_to_right_in_english(): void
    {
        $user = $this->person();
        $html = (new LoginCodeMail('123456'))->greet($user)->locale('ar')->render();
        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('السلام عليكم ورحمة الله وبركاته', $html);
        $this->assertStringContainsString('م. سامر', $html);

        $english = (new PasswordResetMail('https://portal.example/reset/x'))->greet($user)->locale('en')->render();
        $this->assertStringContainsString('dir="ltr"', $english);
        $this->assertStringContainsString('Eng. Samer', $english);
        // النسخة الإنجليزية بلا حرف عربي.
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $english);
    }

    public function test_the_invited_person_chooses_language_gender_and_title(): void
    {
        $user = User::factory()->invited()->create(['gender' => null]);
        $url = route('activate', AccountLinks::issue($user, LinkPurpose::Invite, now()->addHour()));

        $this->get($url)->assertOk()->assertSee(__('portal.honorific.hrh.m'));
        $this->get(route('language', 'en'))->assertRedirect($url);
        $this->withCredentials()->withUnencryptedCookie('portal_locale', 'en')
            ->post($url, $this->activation(changes: ['gender' => '', 'honorific' => 'king']))
            ->assertSessionHasErrors(['gender', 'honorific']);
        $this->withUnencryptedCookie('portal_locale', 'en')
            ->post($url, $this->activation(changes: ['honorific' => 'fadl']))
            ->assertSessionHasErrors(['honorific']);
        $this->withUnencryptedCookie('portal_locale', 'en')->post($url, $this->activation())->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame(['en', Gender::Female, Honorific::Engineer], [$user->locale, $user->gender, $user->honorific]);
    }

    public function test_a_title_typed_inside_a_client_name_is_read_correctly(): void
    {
        $cases = [
            'م/ سامر فهد' => 'سعادة م. سامر فهد،',
            'المهندس/ أحمد' => 'سعادة المهندس أحمد،',
            'أ.د محمد' => 'سعادة أ.د محمد،',
            'أ. داود علي' => 'سعادة أ. داود علي،',
            'دكتور خالد' => 'سعادة دكتور خالد،',
            'صاحب السمو الأمير فيصل' => 'صاحب السمو الأمير فيصل،',
            'معالي الدكتور خالد' => 'معالي الدكتور خالد،',
            'الشيخ خالد' => 'الشيخ خالد،',
            'الشيخلي محمد' => 'سعادة أ. الشيخلي محمد،',
            'معالي العتيبي' => 'سعادة أ. معالي العتيبي،',
        ];

        foreach ($cases as $name => $expected) {
            $this->assertSame($expected, Greeting::formal($this->person(['name' => $name, 'honorific' => null])), $name);
        }

        app()->setLocale('en');
        Carbon::setTestNow(Carbon::parse('2026-12-29 09:00', 'UTC'));
        $this->assertSame('Good evening Eng. Abd Al Rahman,', Greeting::daily($this->person(['name_en' => 'Abd Al Rahman Saleh'])));
        $this->assertSame('Your Excellency,', Greeting::formal($this->person(['name_en' => null, 'honorific' => Honorific::Excellency])));
    }

    public function test_a_client_choosing_english_is_addressed_by_an_english_name(): void
    {
        $client = User::factory()->invited()->create(['kind' => 'client', 'name' => 'سلمى', 'name_en' => null, 'gender' => null]);
        $url = route('activate', AccountLinks::issue($client, LinkPurpose::Invite, now()->addHour()));
        $english = fn () => $this->withCredentials()->withUnencryptedCookie('portal_locale', 'en');

        $english()->get($url)->assertOk()->assertSee('name="name_en"', false);
        $english()->post($url, $this->activation())->assertSessionHasErrors(['name_en']);
        $english()->post($url, $this->activation(changes: ['name_en' => 'Salma']))->assertSessionHasNoErrors();

        app()->setLocale('en');
        $this->assertSame('Dear Eng. Salma,', Greeting::formal($client->fresh()));
    }

    public function test_mail_and_portal_use_the_saved_language(): void
    {
        Mail::fake();
        $user = User::factory()->create(['locale' => 'en']);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => UserFactory::PASSWORD])->assertRedirect(route('two-factor'));
        $this->get(route('two-factor'));
        Mail::assertSent(LoginCodeMail::class, fn (LoginCodeMail $mail) => $mail->locale === 'en');
        $this->post(route('two-factor.verify'), $this->boxes(Mail::sent(LoginCodeMail::class)->last()->code))
            ->assertPlainCookie('portal_locale', 'en');
    }

    public function test_the_logo_is_centred_and_the_wave_is_fresh_in_every_language_and_form(): void
    {
        foreach (['ar', 'en'] as $locale) {
            foreach ([Gender::Male, Gender::Female, null] as $gender) {
                $html = (new LoginCodeMail('482913'))->greet($this->person(['gender' => $gender]))->locale($locale)->render();
                $cell = substr($html, 0, (int) strpos($html, 'images/mail/logo'));
                $cell = substr($cell, (int) strrpos($cell, '<td'));
                $this->assertStringContainsString('align="center"', $cell, $locale);
                $this->assertStringContainsString('text-align:center', $cell, $locale);
                // رابط الموجة ببصمة محتواها، فلا تبقى القديمة محفوظة في الشبكة.
                $this->assertMatchesRegularExpression('~images/mail/wave\.png\?v=[0-9a-f]{8}"~', $html);
            }
        }
    }

    public function test_the_closing_follows_gender_and_the_rights_year_follows_riyadh(): void
    {
        // آخر يوم في 2026 بالتوقيت العالمي هو أول يوم في 2027 بالرياض.
        Carbon::setTestNow(Carbon::parse('2026-12-31 22:00', 'UTC'));

        foreach ([[Gender::Male, 'شكرًا لك،'], [Gender::Female, 'شكرًا لكِ،'], [null, 'شكرًا لك،']] as [$gender, $closing]) {
            $html = (new LoginCodeMail('482913'))->greet($this->person(['gender' => $gender]))->locale('ar')->render();

            $this->assertStringContainsString('alt="'.$closing.'"', $html);
            $this->assertStringContainsString('لتقنية المعلومات © 2027', $html);
            // دعوة الضغط على الزر تتبع الجنس أيضًا.
            $reset = (new PasswordResetMail('https://portal.example/reset/x'))->greet($this->person(['gender' => $gender]))->locale('ar')->render();
            $this->assertStringContainsString(match ($gender) {
                Gender::Female => 'اضغطي على الزر بالأسفل', Gender::Male => 'اضغط على الزر بالأسفل', null => 'المتابعة من الزر بالأسفل',
            }, $reset);

            foreach (config('portal.links') as $url) {
                $this->assertStringContainsString('href="'.$url.'"', $html);
            }
        }
    }
}
