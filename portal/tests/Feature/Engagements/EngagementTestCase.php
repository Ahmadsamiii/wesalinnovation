<?php

namespace Tests\Feature\Engagements;

use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Models\Engagement;
use App\Models\ProjectTask;
use App\Models\User;
use App\Support\Engagements\EngagementDefaults;
use App\Support\Engagements\EngagementDrafts;
use App\Support\Engagements\EngagementFlow;
use App\Support\Engagements\EngagementInput;
use App\Support\Engagements\EngagementRefused;
use App\Support\Engagements\EngagementSigning;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Contracts\ContractTestCase;

/**
 * مشروع وهمي ومديره ومدير تنفيذي ومحامٍ، ومقدم خدمة وهمي. دور المحامي شاغر ما لم يُطلب
 * بـ withLegal()، كما هو الحال في الشركة الآن.
 */
abstract class EngagementTestCase extends ContractTestCase
{
    protected const PERSON = 'sami@provider.example';

    protected function setUp(): void
    {
        parent::setUp();
        $this->vacate(PortalSystem::Legal);
    }

    protected function withLegal(): void
    {
        $this->grant($this->lawyer, PortalSystem::Legal, 'lawyer');
    }

    /**
     * ما يرسله نموذج مكتمل لفرد، لعقد تنفيذ وحده ما لم يُطلب غيره. الأسماء والأرقام وهمية.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected function form(array $changes = [], string $locale = 'ar'): array
    {
        $form = EngagementInput::form($this->project, locale: $locale);
        $amounts = ['1000', '500.50', '499.50'];

        foreach ($form['payments'] as $index => $row) {
            $form['payments'][$index]['amount'] = $amounts[$index];
        }

        return $changes + [
            'name' => 'سامي التجريبي', 'name_en' => 'Sami Sample', 'id_number' => '2000000006', 'id_checked' => '1',
            'address' => $locale === 'en' ? '1 Sample Street, Abha' : '1 شارع التجربة، أبها', 'phone' => '0533333333', 'email' => 'Sami@Provider.example',
            'tasks' => $this->project->tasks()->pluck('id')->map(fn (int $id): string => (string) $id)->all(), 'starts_on' => '2027-01-10',
        ] + $form;
    }

    /**
     * ما يتغير في النموذج لعقد يشمل التشغيل والدعم 12 شهرًا.
     *
     * @return array<string, mixed>
     */
    protected function support(string $locale = 'ar'): array
    {
        $proposed = EngagementDefaults::of($this->project, $locale, 12);

        return [
            'support' => 'yes', 'support_months' => '12', 'excluded' => $proposed['excluded'], 'terms' => $proposed['terms'], 'deliverables' => $proposed['deliverables'],
            'payments' => array_map(fn (array $row, string $amount): array => ['amount' => $amount] + $row, $proposed['payments'], ['1000', '250.50', '250', '250', '249.50']),
        ];
    }

    /**
     * @param  array<string, mixed>  $form
     * @return array<string, mixed>
     */
    protected function read(array $form): array
    {
        return EngagementInput::read(Request::create('/', 'POST', $form), $this->project);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    protected function newEngagement(array $changes = [], string $locale = 'ar', bool $proof = true): Engagement
    {
        return EngagementDrafts::create($this->project, $this->pm, $this->read($this->form($changes, $locale)), $proof ? $this->proofFile() : null);
    }

    protected function proofFile(string $name = 'إثبات.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\nproof of a sample person");
    }

    /** تنفيذ الخطوات بالترتيب حتى يصل العقد إلى الخطوة المطلوبة. */
    protected function reached(string $step, ?Engagement $engagement = null): Engagement
    {
        $engagement ??= $this->newEngagement();

        while ($engagement->step !== $step) {
            $engagement = match ($engagement->step) {
                'draft' => EngagementFlow::send($engagement, $this->pm),
                'legal' => EngagementFlow::approve($engagement, $this->lawyer),
                'ceo' => $this->signBy($this->ceo, $engagement),
                'person' => $this->signBy($this->person(), $engagement),
            };
        }

        return $engagement->fresh();
    }

    protected function signBy(User $by, Engagement $engagement): Engagement
    {
        $held = ['step' => $engagement->step, 'version' => $engagement->current_version_id, 'strokes' => json_decode($this->strokes(), true)];

        return EngagementSigning::sign($engagement, $by, $held, Request::create('/', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7', 'HTTP_USER_AGENT' => 'Test browser']));
    }

    /** مقدم الخدمة بعد تفعيل حسابه. */
    protected function person(string $email = self::PERSON): User
    {
        $user = User::where('email', $email)->sole();
        $user->status === UserStatus::Invited && $user->forceFill(['status' => UserStatus::Active, 'password' => 'Sample-Password-1', 'activated_at' => now()])->save();

        return $user;
    }

    protected function task(string $code): ProjectTask
    {
        return $this->project->tasks()->where('code', $code)->sole();
    }

    protected function refused(string $reason, Closure $do): EngagementRefused
    {
        try {
            $do();
        } catch (EngagementRefused $refusal) {
            $this->assertSame($reason, $refusal->reason);

            return $refusal;
        }

        $this->fail('Expected a refusal: '.$reason);
    }

    /**
     * سجل العقد بترتيبه، بلا البادئة.
     *
     * @return list<string>
     */
    protected function history(Engagement $engagement): array
    {
        return $this->project->events()->where('meta->engagement', $engagement->id)->orderBy('id')->pluck('type')
            ->map(fn (string $type): string => str_replace('engagement_', '', $type))->all();
    }
}
