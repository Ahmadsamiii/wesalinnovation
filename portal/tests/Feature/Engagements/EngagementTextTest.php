<?php

namespace Tests\Feature\Engagements;

use App\Models\Engagement;
use App\Models\ProjectMember;
use App\Support\Contracts\Document;
use App\Support\Engagements\EngagementDefaults;
use App\Support\Engagements\EngagementDocument;
use App\Support\Engagements\EngagementDrafts;
use App\Support\Engagements\EngagementFacts;
use App\Support\Engagements\EngagementFiles;
use App\Support\Engagements\EngagementFlow;
use App\Support\Engagements\EngagementInput;
use App\Support\Engagements\EngagementMoved;
use App\Support\Engagements\EngagementRefused;
use App\Support\Engagements\EngagementSigning;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Unit\Pdf\PdfReader;

/** حقول العقد ونصه وملفه بالعربية والإنجليزية، وما ينقصه، وما يُحفظ مشفّرًا. */
class EngagementTextTest extends EngagementTestCase
{
    public function test_the_proposed_form_fits_the_project(): void
    {
        $this->project->update(['duration_days' => 60]);

        foreach (['ar' => ['اليوم 20', 'اليوم 44', 'اليوم 54', 'اليوم 54'], 'en' => ['Day 20', 'Day 44', 'Day 54', 'Day 54']] as $locale => $days) {
            $form = EngagementInput::form($this->project, locale: $locale);
            $this->assertSame(['no', null, 60, 'person', $locale, false], [$form['support'], $form['support_months'], $form['days'], $form['party'], $form['locale'], $form['id_checked']]);
            $this->assertSame($days, array_column($form['deliverables'], 'due'));
            $this->assertSame(['', '', ''], array_column($form['payments'], 'amount'));
            $this->assertSame(EngagementInput::TERMS, array_keys($form['terms']));
            $this->assertDoesNotMatchRegularExpression('/ضمان|محكمة|warranty|court/iu', json_encode($form, JSON_UNESCAPED_UNICODE));
            $this->assertNoArabic($locale === 'en' ? json_encode($form, JSON_UNESCAPED_UNICODE) : '', 'form');

            $support = EngagementDefaults::of($this->project, $locale, 12);
            $this->assertSame([5, 5, 12], [count($support['deliverables']), count($support['payments']), $support['support_months']]);
            $this->assertNotSame([$form['terms']['cure'], $form['terms']['notice'], $form['excluded']], [$support['terms']['cure'], $support['terms']['notice'], $support['excluded']]);
        }
    }

    public function test_support_tasks_are_proposed_only_with_support(): void
    {
        $all = $this->project->tasks()->orderBy('id')->pluck('id')->all();
        $this->assertSame($all, EngagementDefaults::of($this->project, 'ar')['tasks']);
        $phase = $this->project->phases()->create(['position' => 2, 'name' => 'التشغيل والدعم الفني', 'schedule' => 'بعد الإطلاق', 'amount_halalas' => 0]);
        $task = $this->project->tasks()->create(['project_phase_id' => $phase->id, 'code' => 'T03', 'name' => 'معالجة البلاغات', 'description' => 'وصف', 'amount_halalas' => 0]);
        $this->assertSame($all, EngagementDefaults::of($this->project, 'ar')['tasks']);
        $this->assertSame([...$all, $task->id], EngagementDefaults::of($this->project, 'ar', 12)['tasks']);
        // مرحلة تجمع الإطلاق والدعم تبقى مهامها، إلا ما سُمّي بالدعم.
        $phase->update(['name' => 'الإطلاق والدعم']);
        $this->assertSame([...$all, $task->id], EngagementDefaults::of($this->project, 'ar')['tasks']);
        $task->update(['name' => 'الدعم الفني']);
        $this->assertSame($all, EngagementDefaults::of($this->project, 'ar')['tasks']);
    }

    public function test_the_contract_value_fills_untouched_payments(): void
    {
        $empty = fn (array $amounts, string $value): array => ['value' => $value, 'payments' => array_map(fn (string $amount): array => ['name' => 'أ', 'amount' => $amount, 'due' => 'ب'], $amounts)];
        $amounts = fn (array $changes): array => array_column($this->read($changes + $this->form())['payments'], 'amount');

        $this->assertSame([150000, 500000, 350000], $amounts($empty(['', '', ''], '10,000')));
        // الأخيرة تحمل كسر التقريب، فيساوي المجموع القيمة.
        $this->assertSame([15015, 50051, 35035], $amounts($empty(['', '', ''], '1001.01')));
        $this->assertSame([300000, 1000000, 700000], $amounts($empty(['1500', '5000', '3500'], '20000')));
        $this->assertSame([100000, 50050, 49950], $amounts($empty(['1000', '500.50', '499.50'], '2000')));

        foreach ([['1000', '5000', '4000'], ['', '']] as $typed) {
            try {
                $amounts($empty($typed, '20000'));
                $this->fail('Accepted');
            } catch (ValidationException $error) {
                $this->assertSame(['value'], array_keys($error->errors()));
            }
        }
    }

    public function test_the_identity_number_is_checked_and_confirmed(): void
    {
        $this->assertSame('2000000006', $this->read($this->form(['id_number' => '٢٠٠٠ ٠٠٠٠٠٦']))['id_number']);

        foreach (['2000000001', '3000000004', '200000006', 'A000000006', '20000000060'] as $wrong) {
            try {
                $this->read($this->form(['id_number' => $wrong]));
                $this->fail('Accepted '.$wrong);
            } catch (ValidationException $error) {
                $this->assertSame(['id_number' => ['رقم الهوية أو الإقامة غير صحيح. يُراجع الرقم في الوثيقة نفسها.']], $error->errors());
            }
        }

        // السجل التجاري ليس رقم هوية.
        $this->read($this->form(['party' => 'company', 'id_number' => '5850000000']));

        $engagement = $this->newEngagement();
        $first = $engagement->input['id_checked'];
        $this->assertSame(['2000000006', $this->pm->id], [$first['number'], $first['by']]);
        $this->travel(1)->days();
        $save = fn (array $changes): Engagement => $engagement = EngagementDrafts::update($engagement, $this->pm, $this->read($this->form($changes)));
        $this->assertSame($first, $save([])->input['id_checked']);
        $changed = $save(['id_number' => '1000000008']);
        $this->assertNotSame($first['at'], $changed->input['id_checked']['at']);
        $unchecked = $save(['id_checked' => '']);
        $this->assertSame([['section' => 'provider', 'field' => 'id_checked', 'text' => 'تأكيد الاطلاع على الهوية أو الإقامة السارية ومطابقة رقمها']], EngagementInput::missing($unchecked));
        $this->refused('missing', fn () => EngagementFlow::send($unchecked, $this->pm));
    }

    public function test_the_text_follows_the_choice_of_support(): void
    {
        foreach (['ar' => '/الدعم الفني بعد انتهاء العقد/u', 'en' => '/technical support after the Contract ends/'] as $locale => $outside) {
            app()->setLocale($locale);
            $delivery = EngagementDocument::of($this->newEngagement(locale: $locale));
            $support = EngagementDocument::of($this->newEngagement($this->support($locale), $locale));
            $this->assertSame(['delivery', 'services'], [$delivery['kind'], $support['kind']]);
            $this->assertMatchesRegularExpression($outside, implode("\n", Document::units($delivery)));
            $this->assertDoesNotMatchRegularExpression($outside, implode("\n", Document::units($support)));
            $this->assertSame([[], []], [EngagementDocument::faults($delivery), EngagementDocument::faults($support)]);
            $labels = array_column(EngagementFacts::summary($this->newEngagement(locale: $locale)), 0);
            $this->assertSame([], preg_grep('/الدعم|المتوقعة|support|Expected/iu', $labels));
        }

        $this->assertThrows(fn () => $this->read($this->form(['support' => 'yes', 'support_months' => ''])), ValidationException::class);
        $this->assertNull($this->read($this->form(['support' => 'no', 'support_months' => '12']))['support_months']);
    }

    public function test_an_empty_draft_is_saved_and_names_all_it_lacks(): void
    {
        $engagement = EngagementDrafts::create($this->project, $this->pm, $this->read(['party' => 'person', 'locale' => 'ar']));
        $this->assertNull($engagement->ends_on);
        $missing = EngagementInput::missing($engagement->fresh());
        $texts = array_column($missing, 'text');

        foreach (['اسم مقدم الخدمة', 'رقم الهوية أو الإقامة', 'البريد الإلكتروني', 'الإثبات النظامي لتقديم الخدمة', 'خدمة واحدة على الأقل من خطة المشروع أو مكتوبة',
            'مخرج واحد على الأقل', 'دفعة واحدة على الأقل', 'تاريخ البداية', 'مدة مراجعة المخرج', 'أدوات الذكاء الاصطناعي المعتمدة'] as $text) {
            $this->assertContains($text, $texts);
        }

        // عقد بلا مدة دعم عقد تنفيذ وحده، لا عقد ناقص.
        $this->assertNotContains('مدة التشغيل والدعم', $texts);

        $refusal = $this->refused('missing', fn () => EngagementFlow::send($engagement, $this->pm));
        $this->assertStringContainsString('اسم مقدم الخدمة، ', $refusal->text());
        $this->assertSame(['draft', 0], [$engagement->fresh()->step, $engagement->versions()->count()]);
        $this->assertStringStartsWith('%PDF', app(EngagementFiles::class)->preview($engagement)['pdf']);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @param  list<string>  $gap  القسم والحقل والنص
     */
    #[DataProvider('gaps')]
    public function test_one_gap_is_named_with_its_place(array $changes, string $locale, array $gap): void
    {
        $engagement = $this->newEngagement($changes, $locale);
        app()->setLocale($locale);
        $this->assertSame([array_combine(['section', 'field', 'text'], $gap)], EngagementInput::missing($engagement));
    }

    /**
     * @return array<string, array{array<string, mixed>, string, list<string>}>
     */
    public static function gaps(): array
    {
        $payment = [['name' => 'الأولى', 'amount' => '', 'due' => 'بعد الاعتماد']];
        $company = ['party' => 'company', 'name' => 'منشأة تجريبية', 'rep_name' => 'سامي التجريبي'];

        return [
            'amount' => [['payments' => $payment], 'ar', ['deliverables', 'payments.0.amount', 'القيمة في الدفعة رقم 1']],
            'zero amount' => [['payments' => [['amount' => '0'] + $payment[0]]], 'ar', ['deliverables', 'payments.0.amount', 'القيمة في الدفعة رقم 1']],
            'representative' => [$company, 'ar', ['provider', 'rep_title', 'صفة ممثل المنشأة']],
            'added service' => [['services' => [['name' => 'خدمة', 'about' => '']]], 'ar', ['services', 'services.0.about', 'ما تشمله في الخدمة المضافة رقم 1']],
            'term' => [['terms' => ['notice' => '', 'review' => '3 أيام عمل', 'fix' => 'يومان', 'pay' => '10 أيام', 'cure' => '10 أيام', 'conf' => 'سنتين', 'rate' => '1%', 'cap' => '10%', 'amicable' => '15 يومًا']], 'ar', ['terms', 'terms.notice', 'مدة إشعار الإنهاء']],
            'arabic address' => [['address' => 'أبها'], 'en', ['provider', 'address', '"Address" written in English, the contract language']],
            'arabic name' => [['name_en' => ''], 'en', ['provider', 'name_en', 'Name in English']],
        ];
    }

    public function test_an_english_contract_needs_english_project_texts(): void
    {
        $this->task('T01')->update(['description_en' => null]);
        $this->project->update(['manager_name_en' => null]);
        app()->setLocale('en');
        $this->assertSame(['tasks', 'locale'], array_column(EngagementInput::missing($this->newEngagement(locale: 'en')), 'field'));
    }

    public function test_changing_the_language_moves_untouched_proposals_and_keeps_what_was_typed(): void
    {
        $form = $this->form(['excluded' => ['Written by hand']]);
        $form['deliverables'][0]['name'] = 'Something else';
        $input = $this->read(['locale' => 'en', 'address' => '1 Sample Street'] + $form);
        $this->assertSame(['Software development', '3 working days', 'Something else', 'Day 10', 'Written by hand', 'First'],
            [$input['service'], $input['terms']['review'], $input['deliverables'][0]['name'], $input['deliverables'][0]['due'], $input['excluded'][0], $input['payments'][0]['name']]);
    }

    public function test_wrong_values_are_refused_with_the_field(): void
    {
        $this->staff('someone@example.net');
        $wrong = ['phone' => 'call me', 'days' => '0', 'support' => 'yes', 'support_months' => '61', 'id_number' => '123', 'starts_on' => '10/01/2027', 'email' => 'someone@example.net', 'locale' => 'fr',
            'payments' => [['name' => 'x', 'amount' => '12,5.555', 'due' => 'y']], 'address' => str_repeat('a', 301)];

        try {
            $this->read($wrong + $this->form());
            $this->fail('Accepted');
        } catch (ValidationException $error) {
            $this->assertEqualsCanonicalizing(['phone', 'days', 'support_months', 'id_number', 'starts_on', 'email', 'locale', 'payments.0.amount', 'address'], array_keys($error->errors()));
            $this->assertSame('هذا البريد مسجل لحساب داخلي في البوابة. يلزم بريد آخر.', $error->errors()['email'][0]);
            $this->assertSame('النص أطول من الحد المسموح، وهو 300 حرف.', $error->errors()['address'][0]);
        }

        foreach (['owner@example.sa' => 'عميل', 'someone@wesalinnovation.sa' => 'بريد الشركة'] as $email => $word) {
            try {
                $this->read(['email' => $email] + $this->form());
                $this->fail('Accepted '.$email);
            } catch (ValidationException $error) {
                $this->assertStringContainsString($word, $error->errors()['email'][0]);
            }
        }
    }

    public function test_tasks_of_another_project_do_not_enter(): void
    {
        $other = $this->newProject('TESTOFF2')->tasks()->pluck('id')->all();
        $this->assertSame([], $this->read(['tasks' => $other] + $this->form())['tasks']);
        $input = $this->read(['tasks' => ["{$this->task('T02')->id}", 'x', ['1']], 'given' => "سطر أول\n\n سطر ثان ", 'payments' => [['name' => 'أ', 'amount' => '١٬٢٣٤٫٥٠', 'due' => 'ب']]] + $this->form());
        $this->assertSame([[$this->task('T02')->id], ['سطر أول', 'سطر ثان']], [$input['tasks'], $input['given']]);
        $this->assertSame(123450, $input['payments'][0]['amount']);
    }

    public function test_the_arabic_text_is_filled_from_the_form(): void
    {
        $document = EngagementDocument::of($this->newEngagement(['special' => ['شرط أول.', 'شرط ثان.']]));
        $units = implode("\n", Document::units($document));

        foreach (['سامي التجريبي، رقم الهوية أو الإقامة 2000000006، والعنوان 1 شارع التجربة، أبها، ورقم الجوال 0533333333.', 'والتسمية في هذا العقد: «الطرف الثاني»', '5 أيام عمل',
            'واجهات', 'تدريب', 'ألفا ريال', 'اليوم 22', 'شرط ثان.', '30 يوم عمل'] as $text) {
            $this->assertStringContainsString($text, $units);
        }

        $this->assertStringContainsString('عقد تقديم خدمات تطوير برمجيات', $document['name']);
        $this->assertStringNotContainsString('{{', $units);
        $this->assertStringNotContainsString('24,000', json_encode($document, JSON_UNESCAPED_UNICODE));
        $this->assertSame([], EngagementDocument::faults($document));
        $articles = array_values(array_filter($document['parts'], fn (array $part): bool => $part['kind'] === 'article'));
        $this->assertSame(['شروط خاصة', 'a'.(count($articles) - 1)], [end($articles)['title'], end($articles)['key']]);
        // أول ثلاثة صفوف من المكونات السابقة تبقى فارغة ليعبئها مقدم الخدمة.
        $this->assertTrue(collect(end($document['parts'])['blocks'])->firstWhere('type', 'table')['together']);
    }

    public function test_an_establishment_is_written_with_its_representative(): void
    {
        $company = ['party' => 'company', 'name' => 'منشأة تجريبية', 'name_en' => 'Sample Establishment', 'rep_name' => 'سامي التجريبي', 'rep_title' => 'المدير العام'];
        $units = implode("\n", Document::units(EngagementDocument::of($this->newEngagement($company))));
        $this->assertStringContainsString('منشأة تجريبية، سجل تجاري رقم 2000000006', $units);
        $this->assertStringContainsString('ويمثلها في هذا العقد سامي التجريبي بصفة المدير العام. والتسمية في هذا العقد: «الطرف الثاني»', $units);
        $this->assertSame(['name' => 'سامي التجريبي', 'title' => 'المدير العام', 'entity' => 'منشأة تجريبية'], EngagementSigning::shown($this->reached('person', $this->newEngagement($company))));
    }

    public function test_the_english_text_and_files_have_no_arabic(): void
    {
        $engagement = $this->newEngagement(['special' => ['Meetings are held online.']], 'en');
        $this->assertSame([], EngagementInput::missing($engagement));
        $this->assertNoArabic(json_encode(EngagementDocument::of($engagement), JSON_UNESCAPED_UNICODE), 'document');
        $done = $this->reached('done', $engagement);

        foreach ([app(EngagementFiles::class)->preview($engagement), app(EngagementFiles::class)->copy($done)] as $file) {
            $this->assertNoArabic($file['name'], 'name');
            $text = implode("\n", PdfReader::pages($file['pdf']));
            $this->assertNoArabic($text, 'pdf');
            $this->assertStringContainsString('Sami', $text);
        }

        $this->assertStringContainsString('WI-S-2027-0001', $text);
    }

    public function test_the_signed_file_is_kept_and_checked(): void
    {
        $engagement = $this->reached('done');
        $files = app(EngagementFiles::class);
        $pdf = $files->copy($engagement)['pdf'];
        $this->assertSame([hash('sha256', $pdf), 'عقد الخدمات الموقّع WI-S-2027-0001.pdf'], [$engagement->signed_hash, $files->copy($engagement)['name']]);
        $this->assertSame($pdf, $files->for($engagement, $this->person())['pdf']);
        $this->assertNull($files->for($engagement, $this->owner));
        $this->assertSame(0, $this->project->files()->count());

        Log::spy();
        Storage::disk('local')->put($engagement->signed_path, $pdf.' ');
        $this->assertNull($files->copy($engagement));
        Log::shouldHaveReceived('error')->once();
    }

    public function test_a_failed_signing_leaves_no_file_and_no_signature(): void
    {
        $engagement = $this->reached('person');
        $before = Storage::disk('local')->allFiles('engagements');
        $this->person();
        ProjectMember::creating(fn () => throw new RuntimeException('Broken'));
        $this->assertThrows(fn () => $this->signBy($this->person(), $engagement), RuntimeException::class, 'Broken');
        ProjectMember::flushEventListeners();
        $this->assertSame($before, Storage::disk('local')->allFiles('engagements'));
        $this->assertSame(['person', null, 1], [$engagement->fresh()->step, $engagement->fresh()->number, $engagement->signatures()->count()]);
        $this->assertSame('WI-S-2027-0001', $this->reached('done', $engagement->fresh())->number);
    }

    public function test_the_signature_page_of_an_individual(): void
    {
        $page = function (Engagement $engagement): string {
            $pages = PdfReader::pages(app(EngagementFiles::class)->preview($engagement)['pdf']);

            return collect($pages)->sole(fn (string $text): bool => str_contains($text, PdfReader::reversed('الختم')));
        };
        $count = fn (string $text, string $word): int => substr_count($text, PdfReader::reversed($word)."\n");
        $person = $page($this->newEngagement());
        // بطاقة الشركة وحدها فيها الصفة والختم. والإقرار مع البطاقتين في صفحة واحدة.
        $this->assertSame([1, 1, 2], [$count($person, 'الصفة'), $count($person, 'الختم'), $count($person, 'التوقيع')]);
        $this->assertStringContainsString(PdfReader::reversed('أقر'), $person);

        $company = $page($this->newEngagement(['party' => 'company', 'name' => 'منشأة تجريبية', 'rep_name' => 'سامي التجريبي', 'rep_title' => 'المدير العام']));
        $this->assertSame([2, 2], [$count($company, 'الصفة'), $count($company, 'الختم')]);

        $blank = $page(EngagementDrafts::create($this->project, $this->pm, $this->read(['locale' => 'ar'])));
        $this->assertStringContainsString('....................', $blank);
        $this->assertStringNotContainsString(PdfReader::reversed('القيمة'), $blank);
    }

    public function test_the_components_table_stays_on_one_page(): void
    {
        foreach (range(0, 8) as $more) {
            $services = array_fill(0, $more, ['name' => 'خدمة مضافة', 'about' => str_repeat('وصف الخدمة المضافة. ', 6)]);
            $pages = PdfReader::pages(app(EngagementFiles::class)->preview($this->newEngagement(['services' => $services]))['pdf']);
            $rows = array_values(array_filter(array_map(fn (string $page): int => substr_count($page, '....................'), $pages)));
            $this->assertSame([9], $rows, "With $more more services");
        }
    }

    #[DataProvider('contracts')]
    public function test_a_table_that_fits_on_one_page_is_not_split(string $locale, bool $support): void
    {
        $heads = $locale === 'en' ? ['Acceptance criterion', 'Due date'] : [PdfReader::reversed('معيار الاعتماد'), PdfReader::reversed('موعد الاستحقاق')];

        foreach (range(0, 6) as $more) {
            $services = array_fill(0, $more, $locale === 'en' ? ['name' => 'Added service', 'about' => str_repeat('About the added service. ', 6)]
                : ['name' => 'خدمة مضافة', 'about' => str_repeat('وصف الخدمة المضافة. ', 6)]);
            $engagement = $this->newEngagement(['services' => $services] + ($support ? $this->support($locale) : []), $locale);
            $pages = PdfReader::pages(app(EngagementFiles::class)->preview($engagement)['pdf']);

            // رأس الجدول يتكرر في كل صفحة يمتد إليها، فظهوره في صفحة واحدة يعني أنه لم ينقسم.
            foreach ($heads as $head) {
                $this->assertCount(1, array_filter($pages, fn (string $page): bool => in_array($head, array_map(trim(...), explode("\n", $page)), true)), "$head with $more more services");
            }
        }
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function contracts(): array
    {
        return ['delivery ar' => ['ar', false], 'delivery en' => ['en', false], 'support ar' => ['ar', true], 'support en' => ['en', true]];
    }

    public function test_the_person_reads_only_what_the_company_signed(): void
    {
        $files = app(EngagementFiles::class);
        $engagement = $this->reached('person');
        $person = $this->person();
        $this->assertSame('مسودة عقد الخدمات، النسخة 1.pdf', $files->for($engagement, $person)['name']);

        $back = EngagementFlow::return($engagement, $person, [], 'ملاحظة');
        $this->assertNull($files->for($back, $person));
        $this->assertSame('مسودة عقد الخدمات، النسخة 2.pdf', $files->for($back, $this->pm)['name']);
    }

    public function test_personal_details_are_encrypted_at_rest(): void
    {
        $engagement = $this->reached('person');
        EngagementFlow::return($engagement, $this->person(), [], 'ملاحظة سرية');
        $stored = '';

        foreach (['engagements' => ['input'], 'engagement_versions' => ['document'], 'engagement_signatures' => ['strokes'], 'engagement_notes' => ['body']] as $table => $columns) {
            foreach (DB::table($table)->get($columns) as $row) {
                foreach ((array) $row as $value) {
                    $this->assertStringStartsWith('eyJpdiI6', $value, $table);
                    $stored .= $value;
                }
            }
        }

        $all = json_encode([DB::table('engagements')->get(), DB::table('engagement_versions')->get(), DB::table('project_events')->get(), DB::table('audit_logs')->get()], JSON_UNESCAPED_UNICODE);

        foreach (['2000000006', 'شارع التجربة', 'ملاحظة سرية'] as $secret) {
            $this->assertStringNotContainsString($secret, $all.$stored);
        }

        $this->assertArrayNotHasKey('input', $engagement->toArray());
    }

    public function test_the_proof_is_private_and_replaced(): void
    {
        $engagement = $this->newEngagement();
        $files = app(EngagementFiles::class);
        $first = $files->proof($engagement);
        $this->assertSame('إثبات.pdf', $first['name']);
        $this->assertStringNotContainsString('.', basename($first['path']));

        $engagement = EngagementDrafts::update($engagement, $this->pm, $this->read($this->form()), ['step' => 'draft', 'proof' => $this->proofFile('new.pdf')]);
        Storage::disk('local')->assertMissing($first['path']);
        $this->assertSame('new.pdf', $files->proof($engagement)['name']);
        $kept = EngagementDrafts::update($engagement, $this->pm, $this->read($this->form(['phone' => '0544444444'])), ['step' => 'draft']);
        $this->assertSame([$engagement->proof_path, '0544444444'], [$kept->proof_path, $kept->phone]);

        $sent = $this->reached('ceo', $kept);
        $count = count(Storage::disk('local')->allFiles('engagements'));
        $this->assertThrows(fn () => EngagementDrafts::update($sent, $this->pm, $this->read($this->form()), ['proof' => $this->proofFile()]), EngagementMoved::class);
        $this->assertThrows(fn () => EngagementDrafts::update($this->newEngagement(proof: false), $this->ceo, $this->read($this->form()), ['proof' => $this->proofFile()]), HttpException::class);
        $this->assertCount($count, Storage::disk('local')->allFiles('engagements'));
    }

    public function test_two_savings_with_a_proof_leave_one_file(): void
    {
        $engagement = $this->newEngagement();
        [$one, $two] = [$engagement->fresh(), $engagement->fresh()];
        EngagementDrafts::update($one, $this->pm, $this->read($this->form()), ['proof' => $this->proofFile('one.pdf')]);
        $saved = EngagementDrafts::update($two, $this->pm, $this->read($this->form()), ['proof' => $this->proofFile('two.pdf')]);
        // وثيقة لا يشير إليها عقد لا تُحذف من البوابة أبدًا.
        $this->assertSame([$saved->proof_path], Storage::disk('local')->allFiles('engagements'));
        $this->assertSame('two.pdf', $saved->proof_name);
    }

    public function test_a_wrong_proof_file_is_refused(): void
    {
        $request = Request::create('/', 'POST', $this->form(), files: ['proof' => UploadedFile::fake()->create('proof.exe', 10)]);
        $this->assertThrows(fn () => EngagementInput::read($request, $this->project), ValidationException::class);
    }

    public function test_a_symbol_the_file_cannot_draw_is_named(): void
    {
        $this->project->update(['name' => 'منصة 🎈']);
        $engagement = $this->newEngagement();
        $this->assertSame(['text'], array_column(EngagementInput::missing($engagement), 'field'));
        $this->assertThrows(fn () => app(EngagementFiles::class)->preview($engagement), EngagementRefused::class);
    }
}
