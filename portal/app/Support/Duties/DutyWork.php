<?php

namespace App\Support\Duties;

use App\Enums\AuditAction;
use App\Enums\DutyFrequency;
use App\Models\DutyOccurrence;
use App\Models\DutyRule;
use App\Models\User;
use App\Support\Audit;
use App\Support\Projects\WorkingDays;
use Carbon\CarbonImmutable;

/** ما يفعله المسؤول بالموعد: خطواته، وإنجازه بإثباته، وإعادة فتحه، وتسجيل حدث، ومراجعة الالتزام المستمر. */
final class DutyWork
{
    /**
     * يحفظ الخطوات المنجزة وملاحظة الموعد. يُقبل من الخطوات ما هو موجود في القاعدة وحده.
     *
     * @param  list<int>  $steps
     */
    public static function save(DutyOccurrence $occurrence, array $steps, ?string $note): void
    {
        $known = array_keys($occurrence->rule->steps);
        $occurrence->update([
            'steps_done' => array_values(array_intersect($known, $steps)),
            'note' => $note === null || trim($note) === '' ? null : trim($note),
        ]);
    }

    /** الإنجاز يلزمه إثبات واحد على الأقل، ولا يكون لموعد أُنجز. */
    public static function canComplete(DutyOccurrence $occurrence): bool
    {
        return ! $occurrence->isDone() && $occurrence->proofs()->exists();
    }

    public static function complete(DutyOccurrence $occurrence, User $by): bool
    {
        if (! self::canComplete($occurrence)) {
            return false;
        }

        $occurrence->update(['done_by' => $by->id, 'done_at' => now(), 'steps_done' => array_keys($occurrence->rule->steps)]);
        Audit::record(AuditAction::DutyDone, $by, meta: ['duty' => $occurrence->id, 'rule' => $occurrence->rule->code]);

        return true;
    }

    public static function reopen(DutyOccurrence $occurrence, User $by): void
    {
        $occurrence->update(['done_by' => null, 'done_at' => null]);
        Audit::record(AuditAction::DutyReopened, $by, meta: ['duty' => $occurrence->id, 'rule' => $occurrence->rule->code]);
    }

    /** تسجيل حدث وقع في يوم معين. موعده من قاعدته إن كانت لها مدة، وإلا بلا موعد. */
    public static function record(DutyRule $rule, CarbonImmutable $happened, User $by): DutyOccurrence
    {
        $occurrence = $rule->occurrences()->create(['event_on' => $happened, 'due_on' => DutyDates::forEvent($rule, $happened)]);
        Audit::record(AuditAction::DutyEventAdded, $by, meta: ['duty' => $occurrence->id, 'rule' => $rule->code]);

        return $occurrence;
    }

    /** الالتزام المستمر روجع اليوم. */
    public static function check(DutyRule $rule, User $by): void
    {
        $rule->update(['checked_on' => WorkingDays::today()]);
        Audit::record(AuditAction::DutyChecked, $by, meta: ['rule' => $rule->code]);
    }

    /** مراجعته قديمة أو لم تُسجَّل. */
    public static function stale(DutyRule $rule): bool
    {
        return $rule->frequency === DutyFrequency::Ongoing
            && ($rule->checked_on === null || $rule->checked_on->addDays((int) config('duties.check_days')) < WorkingDays::today());
    }
}
