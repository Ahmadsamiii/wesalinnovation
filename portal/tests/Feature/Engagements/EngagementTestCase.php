<?php

namespace Tests\Feature\Engagements;

use App\Enums\PortalSystem;
use App\Models\Engagement;
use App\Models\ProjectTask;
use App\Support\Engagements\EngagementRefused;
use Closure;
use Tests\Feature\Contracts\ContractTestCase;

/**
 * مشروع وهمي ومديره ومدير تنفيذي ومحامٍ، ومقدم خدمة وهمي. دور المحامي شاغر ما لم يُطلب
 * بـ withLegal()، كما هو الحال في الشركة الآن.
 */
abstract class EngagementTestCase extends ContractTestCase
{
    use BuildsEngagements;

    protected function setUp(): void
    {
        parent::setUp();
        $this->vacate(PortalSystem::Legal);
    }

    protected function withLegal(): void
    {
        $this->grant($this->lawyer, PortalSystem::Legal, 'lawyer');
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
