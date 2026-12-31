<?php

namespace Tests\Feature\Engagements;

use App\Enums\AccountKind;
use App\Enums\MemberRole;
use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Models\EngagementSignature;
use App\Models\EngagementVersion;
use App\Models\ProjectMember;
use App\Models\User;
use App\Support\Engagements\EngagementAccess;
use App\Support\Engagements\EngagementFacts;
use App\Support\Engagements\EngagementFlow;
use App\Support\Engagements\EngagementLog;
use App\Support\Engagements\EngagementMoved;
use App\Support\Engagements\EngagementRefused;
use App\Support\Engagements\EngagementSigning;
use App\Support\Engagements\EngagementTasks;
use App\Support\ProjectAccess;
use Carbon\CarbonImmutable;
use Closure;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** خطوات العقد من المسودة إلى النفاذ وما بعده. اليوم الأول الأحد 3 يناير 2027. */
class EngagementFlowTest extends EngagementTestCase
{
    public function test_the_whole_way_with_a_vacant_legal_role(): void
    {
        $engagement = $this->newEngagement();
        $this->assertSame(['draft', 'sami@provider.example', 200000], [$engagement->step, $engagement->email, $engagement->amount_halalas]);

        $engagement = EngagementFlow::send($engagement, $this->pm, ['step' => 'draft', 'version' => null]);
        $this->assertSame('ceo', $engagement->step);
        $this->assertSame([], array_values(array_filter(EngagementFacts::track($engagement), fn (array $step): bool => $step['key'] === 'legal')));
        $this->assertNull($engagement->user_id);
        $this->assertSame(0, User::where('kind', AccountKind::Provider)->count());

        $engagement = $this->signBy($this->ceo, $engagement);
        $this->assertSame('person', $engagement->step);
        $user = User::where('email', self::PERSON)->sole();
        $this->assertSame([AccountKind::Provider, UserStatus::Invited, 'سامي التجريبي', 'Sami Sample', 'ar'], [$user->kind, $user->status, $user->name, $user->name_en, $user->locale]);
        $this->assertSame(0, ProjectMember::where('user_id', $user->id)->count());

        $engagement = $this->signBy($this->person(), $engagement);
        $this->assertSame(['done', 'WI-S-2027-0001'], [$engagement->step, $engagement->number]);
        $member = ProjectMember::where('user_id', $user->id)->sole();
        $this->assertSame([MemberRole::Team, '2027-01-10', $engagement->ends_on->toDateString(), null],
            [$member->role, $member->starts_on->toDateString(), $member->ends_on->toDateString(), $member->stopped_at]);
        $this->assertSame(['created', 'sent', 'legal_skipped', 'ceo_signed', 'person_signed'], $this->history($engagement));
    }

    public function test_the_legal_step_is_used_when_someone_holds_the_role(): void
    {
        $this->withLegal();
        $engagement = EngagementFlow::send($this->newEngagement(), $this->pm);
        $this->assertSame('legal', $engagement->step);
        $this->assertSame('now', collect(EngagementFacts::track($engagement))->firstWhere('key', 'legal')['state']);
        $this->assertSame([$this->lawyer->id], EngagementAccess::waiting($engagement)->pluck('id')->all());
        $this->assertRefusedWith(403, fn () => EngagementFlow::approve($engagement, $this->pm));

        $engagement = EngagementFlow::approve($engagement, $this->lawyer, ['step' => 'legal', 'version' => $engagement->current_version_id]);
        $this->assertSame('ceo', $engagement->step);
        // خلو الدور بعد الاعتماد لا يمحو خطوة مرّ بها العقد.
        $this->vacate(PortalSystem::Legal);
        $this->assertSame('done', collect(EngagementFacts::track($engagement))->firstWhere('key', 'legal')['state']);
        $this->assertSame(['created', 'sent', 'legal_approved'], $this->history($engagement));
    }

    public function test_the_company_signature_waits_for_a_named_ceo(): void
    {
        $admin = $this->admin();
        $this->vacate(PortalSystem::Management);
        $engagement = EngagementFlow::send($this->newEngagement(), $this->pm);
        $this->assertTrue(EngagementSigning::blocked($engagement));
        $this->assertSame('blocked', EngagementFacts::status($engagement)['key']);
        $this->assertSame([$admin->id], EngagementAccess::waiting($engagement)->pluck('id')->all());

        foreach ([$admin, $this->pm, $this->ceo] as $user) {
            $this->assertRefusedWith(403, fn () => $this->signBy($user, $engagement));
        }

        $this->grant($this->ceo, PortalSystem::Management, 'ceo');
        $this->assertSame('ceo', EngagementFacts::status($engagement)['key']);
        $this->assertSame('person', $this->signBy($this->ceo->fresh(), $engagement)->step);
    }

    #[DataProvider('reviewers')]
    public function test_a_return_makes_a_new_version_and_the_ceo_signs_again(string $step, string $who): void
    {
        $this->withLegal();
        $engagement = $this->reached($step);
        $first = $engagement->current_version_id;
        $by = $who === 'person' ? $this->person() : $this->{$who};

        $this->refused('note', fn () => EngagementFlow::return($engagement, $by, [], ' '));
        $engagement = EngagementFlow::return($engagement, $by, ['step' => $step], 'المواعيد تحتاج إلى مراجعة');
        $this->assertSame(['draft', true, 'returned'], [$engagement->step, $engagement->isReturned(), EngagementFacts::status($engagement)['key']]);
        $note = $engagement->notes()->sole();
        $this->assertSame([$step, 'return', 'المواعيد تحتاج إلى مراجعة', $first], [$note->role, $note->kind, $note->body, $note->engagement_version_id]);

        $engagement = $this->reached('person', $engagement);
        $this->assertSame([1, 2], $engagement->versions()->orderBy('number')->pluck('number')->all());
        $this->assertSame('company', $engagement->signatures()->where('engagement_version_id', $engagement->current_version_id)->sole()->party);
        $this->assertSame($step === 'person' ? 1 : 0, $engagement->signatures()->where('engagement_version_id', $first)->count());
        $this->assertSame('done', $this->reached('done', $engagement)->step);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function reviewers(): array
    {
        return ['legal' => ['legal', 'lawyer'], 'ceo' => ['ceo', 'ceo'], 'person' => ['person', 'person']];
    }

    public function test_a_stale_screen_is_refused(): void
    {
        $engagement = $this->newEngagement();
        EngagementFlow::send($engagement, $this->pm, ['step' => 'draft']);
        $this->assertMoved(fn () => EngagementFlow::send($engagement, $this->pm, ['step' => 'draft']));

        $old = $engagement->fresh();
        EngagementFlow::return($old, $this->ceo, [], 'تعديل');
        $new = EngagementFlow::send($old, $this->pm);
        // صفحة فُتحت على النسخة الأولى لا توقّع الثانية، والخطوة واحدة.
        $this->assertMoved(fn () => $this->signBy($this->ceo, $old));
        $this->assertSame(0, EngagementSignature::count());
        $this->assertSame('person', $this->signBy($this->ceo, $new)->step);
        $this->assertMoved(fn () => $this->signBy($this->ceo, $new->fresh()->forceFill(['step' => 'ceo'])));
    }

    public function test_versions_and_signatures_never_change(): void
    {
        $engagement = $this->reached('person');

        foreach ([EngagementVersion::sole(), EngagementSignature::sole()] as $record) {
            foreach ([fn () => $record->forceFill(['created_at' => now()->addDay()])->save(), fn () => $record->delete()] as $change) {
                $this->assertThrows($change, LogicException::class);
            }
        }

        $signature = EngagementSignature::sole();
        $this->assertSame(['company', $this->ceo->id, '203.0.113.7', 'Test browser'], [$signature->party, $signature->user_id, $signature->ip_address, $signature->user_agent]);
        $this->assertSame(config('company.ar.ceo.name'), $signature->name);
        $this->assertSame(64, strlen($signature->document_hash));
        $this->assertSame($engagement->current_version_id, $signature->engagement_version_id);
    }

    public function test_the_manager_cancels_before_the_last_signature(): void
    {
        $engagement = $this->reached('person');
        $person = $this->person();
        $this->assertRefusedWith(403, fn () => EngagementFlow::cancel($engagement, $person, [], 'سبب'));
        $this->refused('note', fn () => EngagementFlow::cancel($engagement, $this->pm, [], ''));

        $engagement = EngagementFlow::cancel($engagement, $this->pm, ['step' => 'person'], 'تغيرت الحاجة');
        $this->assertSame(['cancelled', 'cancelled', 'تغيرت الحاجة'], [$engagement->step, EngagementFacts::status($engagement)['key'], $engagement->cancelled_reason]);
        $this->assertNull(EngagementAccess::readable($person, $engagement));
        $this->assertMoved(fn () => $this->signBy($person, $engagement->fresh()->forceFill(['step' => 'person'])));
        $this->assertMoved(fn () => EngagementFlow::cancel($this->reached('done'), $this->pm, [], 'سبب'));
    }

    public function test_the_launch_date_moves_the_end_and_the_access(): void
    {
        $engagement = $this->reached('done', $this->newEngagement($this->support()));
        $this->assertSame('upcoming', EngagementFacts::status($engagement)['key']);
        $this->travelTo(CarbonImmutable::parse('2027-02-25 10:00', 'Asia/Riyadh'));
        $this->assertSame('active', EngagementFacts::status($engagement)['key']);

        foreach (['2027-01-09', '2027-02-26'] as $wrong) {
            $this->refused('launch_date', fn () => EngagementFlow::launch($engagement, $this->pm, CarbonImmutable::parse($wrong)));
        }

        $engagement = EngagementFlow::launch($engagement, $this->pm, CarbonImmutable::parse('2027-02-25'));
        $this->assertSame(['2027-02-25', '2028-02-25'], [$engagement->launched_on->toDateString(), $engagement->ends_on->toDateString()]);
        $this->assertSame('2028-02-25', ProjectMember::where('user_id', $engagement->user_id)->sole()->ends_on->toDateString());
        $this->assertRefusedWith(403, fn () => EngagementFlow::launch($engagement, $this->ceo, CarbonImmutable::parse('2027-02-25')));
    }

    public function test_a_delivery_contract_ends_with_its_last_day_and_can_be_extended(): void
    {
        $engagement = $this->reached('done');
        // 30 يوم عمل من الأحد 10 يناير، بلا مدة دعم بعدها.
        $this->assertSame([null, '2027-02-18'], [$engagement->support_months, $engagement->ends_on->toDateString()]);
        $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00', 'Asia/Riyadh'));
        $this->assertRefusedWith(403, fn () => EngagementFlow::launch($engagement, $this->pm, CarbonImmutable::parse('2027-02-10')));

        foreach (['2027-02-18', '2027-02-09'] as $wrong) {
            $this->refused('extend_date', fn () => EngagementFlow::extend($engagement, $this->pm, CarbonImmutable::parse($wrong), 'سبب'));
        }

        $this->refused('note', fn () => EngagementFlow::extend($engagement, $this->pm, CarbonImmutable::parse('2027-02-25'), ' '));
        $this->assertRefusedWith(403, fn () => EngagementFlow::extend($engagement, $this->ceo, CarbonImmutable::parse('2027-02-25'), 'سبب'));
        $engagement = EngagementFlow::extend($engagement, $this->pm, CarbonImmutable::parse('2027-02-25'), 'تأخرت ملاحظات العميل');
        $this->assertSame('2027-02-25', $engagement->ends_on->toDateString());
        $this->assertSame('2027-02-25', ProjectMember::where('user_id', $engagement->user_id)->sole()->ends_on->toDateString());
        $note = $engagement->notes()->sole();
        $this->assertSame(['extend', 'pm', 'تأخرت ملاحظات العميل'], [$note->kind, $note->role, $note->body]);
        $this->assertSame('تم تأجيل تاريخ النهاية إلى 25 فبراير 2027', last(EngagementLog::of($engagement, false))['title']);

        $support = $this->reached('done', $this->newEngagement($this->support()));
        $this->assertRefusedWith(403, fn () => EngagementFlow::extend($support, $this->pm, CarbonImmutable::parse('2029-01-01'), 'سبب'));
    }

    public function test_ending_closes_the_project_at_once(): void
    {
        $engagement = $this->reached('done');
        $person = $this->person();
        $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00', 'Asia/Riyadh'));
        $this->assertTrue(ProjectAccess::views($person, $this->project));

        $engagement = EngagementFlow::end($engagement, $this->pm, 'اتفاق الطرفين');
        $this->assertSame(['done', 'ended', 'اتفاق الطرفين'], [$engagement->step, EngagementFacts::status($engagement)['key'], $engagement->end_reason]);
        $this->assertFalse(ProjectAccess::views($person->fresh(), $this->project->fresh()));
        $this->assertNotNull(EngagementAccess::readable($person, $engagement));
        $this->assertSame('2027-01-27', EngagementFacts::readableUntil($engagement)->toDateString());
        $this->assertMoved(fn () => EngagementFlow::end($engagement, $this->pm, 'مرة أخرى'));
    }

    public function test_a_second_contract_keeps_the_project_open_when_the_first_ends(): void
    {
        $first = $this->reached('done');
        $second = $this->reached('done', $this->newEngagement(['starts_on' => '2027-01-17']));
        $this->assertSame([$first->user_id, 'WI-S-2027-0002'], [$second->user_id, $second->number]);
        $member = ProjectMember::where('user_id', $first->user_id)->sole();
        $this->assertSame(['2027-01-10', $second->ends_on->toDateString()], [$member->starts_on->toDateString(), $member->ends_on->toDateString()]);

        EngagementFlow::end($first, $this->pm, 'سبب');
        $member->refresh();
        $this->assertSame([null, '2027-01-17'], [$member->stopped_at, $member->starts_on->toDateString()]);
        EngagementFlow::end($second, $this->pm, 'سبب');
        $this->assertNotNull($member->refresh()->stopped_at);
    }

    public function test_who_may_do_what(): void
    {
        $this->withLegal();
        $admin = $this->admin();
        $outsider = $this->staff('other@wesalinnovation.sa');
        $engagement = $this->newEngagement();
        $expected = ['draft' => ['pm' => 'edit send cancel', 'legal' => '', 'ceo' => '', 'admin' => 'edit send cancel'],
            'legal' => ['pm' => 'cancel', 'legal' => 'approve return', 'ceo' => '', 'admin' => 'approve return cancel'],
            'ceo' => ['pm' => 'cancel', 'legal' => '', 'ceo' => 'return sign', 'admin' => 'return cancel'],
            'person' => ['pm' => 'cancel', 'legal' => '', 'ceo' => '', 'admin' => 'cancel', 'person' => 'return sign'],
            'done' => ['pm' => 'end extend', 'legal' => '', 'ceo' => '', 'admin' => 'end extend', 'person' => '']];

        foreach ($expected as $step => $people) {
            $engagement = $this->reached($step, $engagement);

            foreach ($people as $capacity => $actions) {
                $user = match ($capacity) {
                    'legal' => $this->lawyer, 'admin' => $admin, 'person' => $this->person(), default => $this->{$capacity}
                };
                $this->assertSame([$capacity], EngagementAccess::capacities($user, $engagement), "$capacity at $step");
                $can = array_filter(['edit', 'send', 'approve', 'return', 'sign', 'cancel', 'end', 'launch', 'extend'], fn (string $action): bool => EngagementAccess::canAct($user, $engagement, $action));
                $this->assertSame($actions, implode(' ', $can), "$capacity at $step");
            }

            foreach ([$outsider, $this->owner] as $stranger) {
                $this->assertSame([], EngagementAccess::capacities($stranger, $engagement));
                $this->assertNull(EngagementAccess::readable($stranger, $engagement));
            }
        }
    }

    public function test_tasks_wait_for_one_person_at_a_time(): void
    {
        $waiting = fn (): array => array_map(fn (User $user): int => EngagementTasks::for($user)->count(), [$this->pm, $this->ceo]);
        $engagement = $this->newEngagement();
        // مسودة لم تُرسل تظهر لصاحبها ليكملها، ولا تذكير بها.
        $this->assertSame([1, 0], $waiting());
        $engagement = $this->reached('ceo', $engagement);
        $this->assertSame([0, 1], $waiting());
        $this->assertSame('سامي التجريبي، منصة تجريبية', EngagementTasks::for($this->ceo)->sole()['project']);
        $engagement = $this->reached('person', $engagement);
        $this->assertSame([0, 0], $waiting());
        $this->assertSame($engagement->id, EngagementTasks::for($this->person())->sole()['engagement_id']);
        $this->reached('done', $engagement);
        $this->assertCount(0, EngagementTasks::for($this->person()));
    }

    public function test_the_person_sees_only_his_part_of_the_history(): void
    {
        $engagement = $this->reached('done');
        $this->assertSame(['ceo_signed', 'person_signed'], array_column(EngagementLog::of($engagement, false), 'type'));
        $all = EngagementLog::of($engagement);
        $this->assertSame(['pm', 'مدير المشروع'], [$this->project->events()->where('type', 'engagement_created')->sole()->meta['role'], $all[0]['role']]);
        // السجل لا يحمل اسم مقدم الخدمة ولا بريده.
        $this->assertStringNotContainsString('sami', strtolower($this->project->events()->get()->toJson()));
    }

    private function assertMoved(Closure $do): void
    {
        $this->assertThrows($do, EngagementMoved::class);
    }

    private function assertRefusedWith(int $code, Closure $do): void
    {
        try {
            $do();
        } catch (HttpException $error) {
            $this->assertSame($code, $error->getStatusCode());

            return;
        } catch (EngagementRefused $refusal) {
            $this->fail('Refused with a reason: '.$refusal->reason);
        }

        $this->fail('Expected '.$code);
    }
}
