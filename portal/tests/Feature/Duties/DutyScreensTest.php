<?php

namespace Tests\Feature\Duties;

use App\Http\Middleware\SetLocale;
use App\Models\DutyOccurrence;
use App\Support\Contracts\ContractFacts;
use App\Support\Duties\DutyFilter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;

/** الشاشات بالعربية والإنجليزية، والترشيح، وتنبيه المختص في كل شاشة. */
class DutyScreensTest extends DutiesTestCase
{
    /**
     * @return list<string>
     */
    private function urls(): array
    {
        $duty = $this->duty('zakat');

        return [
            route('duties.index'), route('duties.index', ['tab' => 'events']), route('duties.index', ['tab' => 'standing']), route('duties.calendar'), route('duties.archive'),
            route('duties.show', $duty->id), route('admin.duties'), route('admin.duties.new'), route('admin.duties.rule', $duty->rule->id),
        ];
    }

    public function test_every_screen_opens_in_both_languages_and_english_has_no_arabic(): void
    {
        $this->companyFacts();
        $this->signedIn($this->admin);

        foreach ($this->urls() as $url) {
            $this->get($url)->assertOk();
            $html = $this->withUnencryptedCookie(SetLocale::COOKIE, 'en')->get($url)->assertOk()->getContent();
            $html = $this->withoutEnteredText($html);
            preg_match('/\p{Arabic}+|(?<![\/\w])duties\.[a-z_]+\.[a-z_.]+|duty_mail\./u', $html, $found);
            $this->assertSame([], $found, $url);
            $this->withUnencryptedCookie(SetLocale::COOKIE, 'ar');
        }
    }

    /** ما كتبه مدير النظام في حقول العربية بيانات لا نص واجهة، فلا يُحسب. */
    private function withoutEnteredText(string $html): string
    {
        return (string) preg_replace(['/ value="[^"]*"/u', '/<textarea[^>]*>.*?<\/textarea>/su'], ['', '<textarea></textarea>'], $html);
    }

    public function test_the_empty_screens_have_no_arabic_in_english_either(): void
    {
        $this->signedIn($this->admin);

        foreach ([route('duties.index'), route('duties.calendar'), route('admin.duties')] as $url) {
            $html = $this->withUnencryptedCookie(SetLocale::COOKIE, 'en')->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\p{Arabic}|(?<![\/\w])duties\.[a-z_]+\.[a-z_.]+/u', $html, $url);
            $this->withUnencryptedCookie(SetLocale::COOKIE, 'ar');
        }
    }

    public function test_the_visible_texts_hold_no_long_dashes(): void
    {
        foreach (['ar', 'en'] as $locale) {
            foreach (['duties', 'duty_mail'] as $file) {
                $this->assertDoesNotMatchRegularExpression('/[\x{2013}\x{2014}]/u', json_encode(require lang_path($locale.'/'.$file.'.php'), JSON_UNESCAPED_UNICODE), $locale.'/'.$file);
            }
        }
    }

    public function test_both_languages_carry_the_same_keys(): void
    {
        foreach (['duties', 'duty_mail'] as $file) {
            $keys = fn (string $locale): array => array_keys(Arr::dot(require lang_path($locale.'/'.$file.'.php')));
            $this->assertSame($keys('ar'), $keys('en'), $file);
        }
    }

    public function test_the_list_filters_by_type_and_status_and_counts(): void
    {
        $this->companyFacts();
        $zakat = $this->duty('zakat');
        $insurance = $this->duty('insurance');
        $this->signedIn($this->admin);

        $finance = $this->get(route('duties.index', ['kind' => 'finance']))->assertOk();
        $finance->assertSee(route('duties.show', $zakat->id), false)->assertDontSee(route('duties.show', $insurance->id), false);
        $this->get(route('duties.index', ['kind' => 'people']))->assertSee(route('duties.show', $insurance->id), false)->assertDontSee(route('duties.show', $zakat->id), false);

        // قريب: ما بقي على موعده 30 يومًا أو أقل. الزكاة بعد أربعة أشهر فليست قريبة.
        $this->get(route('duties.index', ['state' => 'soon']))->assertSee(route('duties.show', $insurance->id), false)->assertDontSee(route('duties.show', $zakat->id), false);
        $this->get(route('duties.index', ['state' => 'late']))->assertDontSee(route('duties.show', $insurance->id), false)->assertSee(__('duties.none.filtered'));
        $this->get(route('duties.index', ['state' => 'done']))->assertSee(__('duties.none.filtered'));

        $this->travelTo(now()->parse('2027-01-20 10:00', 'Asia/Riyadh'));
        $this->signedIn($this->admin)->get(route('duties.index', ['state' => 'late']))->assertSee(route('duties.show', $insurance->id), false);
    }

    public function test_unknown_filter_values_fall_back_to_the_default(): void
    {
        $this->companyFacts();
        $this->signedIn($this->admin);

        $this->get(route('duties.index', ['tab' => 'x', 'kind' => 'y', 'state' => 'z']))->assertOk()->assertSee(route('duties.show', $this->duty('zakat')->id), false);
        $this->get('/duties?kind[]=finance&state[]=late')->assertOk();
        $this->assertSame(['dated', 'events', 'standing'], DutyFilter::TABS);
    }

    public function test_the_events_and_ongoing_tabs_list_only_the_readers_rules(): void
    {
        $this->companyFacts();
        $people = $this->people();

        $this->signedIn($people['legal'])->get(route('duties.index', ['tab' => 'events']))->assertOk()
            ->assertSee(route('duties.event', $this->rule('registry_change')->id), false)->assertDontSee(route('duties.event', $this->rule('work_injury')->id), false);
        $this->signedIn($people['hr'])->get(route('duties.index', ['tab' => 'events']))->assertSee(route('duties.event', $this->rule('work_injury')->id), false);
        $this->signedIn($people['it'])->get(route('duties.index', ['tab' => 'standing']))->assertSee(route('duties.check', $this->rule('data_protection')->id), false)
            ->assertDontSee(route('duties.check', $this->rule('privacy_policy')->id), false);
    }

    public function test_a_rule_that_does_not_apply_to_the_company_is_hidden(): void
    {
        $this->facts(['has_employees' => 'no', 'fiscal_year_end' => '2026-12-31']);
        $hr = $this->people()['hr'];

        $this->signedIn($hr)->get(route('duties.index', ['tab' => 'events']))->assertDontSee(route('duties.event', $this->rule('work_injury')->id), false)
            ->assertSee(route('duties.event', $this->rule('establishment_file')->id), false);
        $this->get(route('duties.index', ['tab' => 'standing']))->assertDontSee(route('duties.check', $this->rule('work_rules')->id), false);
    }

    public function test_every_screen_tells_that_a_specialist_reviews_the_dates(): void
    {
        $this->companyFacts();
        $this->signedIn($this->admin);

        foreach ([route('duties.index'), route('duties.calendar'), route('duties.show', $this->duty('zakat')->id)] as $url) {
            $this->get($url)->assertSee(__('duties.review.note'));
        }

        $this->get(route('duties.show', $this->duty('zakat')->id))->assertSee(__('duties.review.pending'));
        $this->rule('zakat')->update(['reviewed_on' => '2027-01-02']);
        $this->get(route('duties.show', $this->duty('zakat')->id))->assertDontSee(__('duties.review.pending'))
            ->assertSee(__('duties.review.done', ['date' => ContractFacts::date(now('Asia/Riyadh')->subDay())]));
    }

    public function test_the_calendar_shows_twelve_months_with_the_dates(): void
    {
        $this->companyFacts();
        $zakat = $this->duty('zakat');
        $page = $this->signedIn($this->admin)->get(route('duties.calendar'))->assertOk();

        $this->assertSame(12, substr_count($page->getContent(), 'class="panel month'));
        $page->assertSee(route('duties.show', $zakat->id), false);
    }

    public function test_the_duty_page_shows_steps_proofs_and_the_finish_button_state(): void
    {
        $this->companyFacts();
        $duty = $this->duty('zakat');
        $this->signedIn($this->people()['accountant']);

        $page = $this->get(route('duties.show', $duty->id))->assertOk();
        foreach ($duty->rule->stepTexts() as $step) {
            $page->assertSee($step);
        }
        $page->assertSee(__('duties.show.finish_need'))->assertSee('disabled', false);

        $this->post(route('duties.proof', $duty->id), ['file' => UploadedFile::fake()->create('r.pdf', 10)]);
        $this->get(route('duties.show', $duty->id))->assertDontSee(__('duties.show.finish_need'))->assertSee('r.pdf');
    }

    public function test_a_page_with_no_such_duty_is_not_found(): void
    {
        $this->signedIn($this->admin)->get(route('duties.show', 99999))->assertNotFound();
        $this->assertSame(0, DutyOccurrence::count());
    }
}
