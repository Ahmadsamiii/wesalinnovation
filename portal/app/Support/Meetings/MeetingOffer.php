<?php

namespace App\Support\Meetings;

use App\Models\Project;
use App\Models\User;
use App\Support\Greeting;
use App\Support\Intake\IntakeRefused;
use App\Support\Intake\OfferTemplate;
use App\Support\Roles\ProjectHandover;
use App\Support\Roles\RoleHolders;
use Illuminate\Support\Facades\URL;

/** العرض الذي فُتح رابط موعده: جهته ومشروعه، والمدير الذي يستقبل الاجتماع. */
class MeetingOffer
{
    /**
     * @param  array{organisation: string, organisation_en: ?string, project: string, project_en: ?string}  $names
     */
    private function __construct(public readonly string $code, public readonly User $host, public readonly array $names, public readonly string $kind = 'meeting', public readonly ?User $signatory = null) {}

    /** لا شيء إن لم يُعرف العرض، أو لم يكن لمديره حساب مفعّل. */
    public static function find(string $code): ?self
    {
        try {
            $data = OfferTemplate::load($code);
        } catch (IntakeRefused) {
            return null;
        }

        $host = self::host($code, $data['manager']['email']);

        return $host === null ? null : new self($code, $host, [
            'organisation' => $data['client']['name'], 'organisation_en' => $data['client']['name_en'] ?? null,
            'project' => $data['project']['name'], 'project_en' => $data['project']['name_en'] ?? null,
        ]);
    }

    /**
     * اجتماع الانطلاق: لمشروع وُقِّع عقده ولم تُفتح أول نقطة اعتماد فيه، ويستقبله مديره.
     * لا شيء إن لم يكن المشروع كذلك، أو لم يكن لمديره حساب مفعّل.
     */
    public static function kickoff(string $code): ?self
    {
        $project = Kickoff::open($code);
        $host = $project?->manager_id === null ? null : RoleHolders::activeStaff()->find($project->manager_id);

        if ($project === null || ! Kickoff::bookable($project) || $host === null || ! Hosts::all()->contains($host)) {
            return null;
        }

        $project->load('client');

        return new self($code, $host, [
            'organisation' => $project->client?->name ?? $project->name, 'organisation_en' => $project->client?->name_en,
            'project' => $project->name, 'project_en' => $project->name_en,
        ], 'kickoff', self::signatory($project));
    }

    /** المفوّض بالتوقيع إن كان من أعضاء المشروع: حسابه يعرف اسمه وبريده، فلا يُسأل عنهما. */
    private static function signatory(Project $project): ?User
    {
        $id = $project->contract?->signatory_id;

        return $id === null ? null : $project->members()->with('user')->whereNull('stopped_at')->where('user_id', $id)->first()?->user;
    }

    /**
     * من يُحجز الموعد باسمه: المفوّض بالتوقيع بحسابه، وإلا كتب من يحجز بياناته.
     *
     * @return ?array{name: string, email: string, titled: string}
     */
    public function contact(): ?array
    {
        return $this->signatory === null ? null : ['name' => $this->signatory->displayName(), 'email' => mb_strtolower($this->signatory->email), 'titled' => Greeting::titled($this->signatory)];
    }

    public function isKickoff(): bool
    {
        return $this->kind === 'kickoff';
    }

    /** آخر ساعة يمكن أن ينتهي عندها الاجتماع: دوام الشركة الرسمي لاجتماع الانطلاق. */
    public function until(): ?int
    {
        return $this->isKickoff() ? config('portal.meeting.kickoff_to') : null;
    }

    /** مدير المشروع إن بدأ، وقبله من سيستلمه. ولا بد أن يرى مواعيده. */
    private static function host(string $code, string $email): ?User
    {
        $manager = Project::where('offer_code', $code)->value('manager_id');
        $named = $manager === null ? User::firstWhere('email', mb_strtolower($email)) : null;
        $host = RoleHolders::activeStaff()->find($manager ?? ($named === null ? null : ProjectHandover::assignee($named)->id));

        return $host !== null && Hosts::all()->contains($host) ? $host : null;
    }

    public function organisation(): string
    {
        return $this->text('organisation');
    }

    public function project(): string
    {
        return $this->text('project');
    }

    /** الرابط الموقّع يكفي وحده، فلا حساب لمن يحجز. */
    public static function url(string $code, string $kind = 'meeting'): string
    {
        return URL::temporarySignedRoute($kind === 'kickoff' ? 'kickoff' : 'meet', now()->addDays(config('portal.meeting.link_days')), ['offer' => $code]);
    }

    private function text(string $field): string
    {
        return (app()->getLocale() === 'en' ? $this->names[$field.'_en'] : null) ?: $this->names[$field];
    }
}
