<?php

namespace App\Support\Meetings;

use App\Models\Meeting;
use App\Models\Project;

/** موعد اجتماع الانطلاق وموعد المشروع: يتبع أحدهما الآخر ما دام الاعتماد الأول لم يُفتح. */
class Kickoff
{
    /** يثبّت يوم الاجتماع موعدًا للانطلاق ويسجّله في سجل المشروع. */
    public static function set(string $offer, string $day, int $hour): void
    {
        $project = self::open($offer, true);

        if ($project !== null && $project->kickoff_date?->toDateString() !== $day) {
            $project->update(['kickoff_date' => $day, 'status' => 'in_progress']);
            $project->events()->create(['user_id' => null, 'type' => 'kickoff_set', 'meta' => ['date' => $day, 'hour' => $hour, 'by' => 'client']]);
        }
    }

    /** أُلغي الموعد: يُطلب موعد جديد من الجهة، إلا إن حُجز غيره في اللحظة نفسها. يُستدعى داخل معاملة الإلغاء. */
    public static function clear(string $offer): void
    {
        $project = self::open($offer, true);

        if ($project !== null && $project->kickoff_date !== null && Meeting::current($offer, 'kickoff') === null) {
            $project->update(['kickoff_date' => null, 'status' => 'contract_signed']);
        }
    }

    /** المشروع الذي ما زال اجتماع انطلاقه ممكنًا: عقده موقّع، ولم تُفتح أول نقطة اعتماد فيه. */
    public static function open(string $offer, bool $lock = false): ?Project
    {
        $project = Project::where('offer_code', $offer)->when($lock, fn ($query) => $query->lockForUpdate())->first();

        return $project !== null && in_array($project->status, ['contract_signed', 'in_progress'], true)
            && ! $project->gates()->whereNotNull('opened_at')->exists() ? $project : null;
    }

    /** الموعد الذي حدّدته الجهة من الرابط أو لم يُحدَّد بعد، لا موعدًا ثبّته مدير المشروع بيده. */
    public static function bookable(Project $project): bool
    {
        return $project->kickoff_date === null || Meeting::current($project->offer_code, 'kickoff') !== null;
    }
}
