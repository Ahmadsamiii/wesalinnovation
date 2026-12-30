<?php

namespace App\Support\Meetings;

use App\Models\Project;
use App\Models\User;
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
    private function __construct(public readonly string $code, public readonly User $host, public readonly array $names) {}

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
    public static function url(string $code): string
    {
        return URL::temporarySignedRoute('meet', now()->addDays(config('portal.meeting.link_days')), ['offer' => $code]);
    }

    private function text(string $field): string
    {
        return (app()->getLocale() === 'en' ? $this->names[$field.'_en'] : null) ?: $this->names[$field];
    }
}
