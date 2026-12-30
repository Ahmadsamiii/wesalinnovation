<?php

namespace App\Support\Meetings;

use App\Mail\MeetingMail;
use App\Models\Meeting;
use App\Models\User;
use App\Support\Projects\Notify;
use App\Support\SafeMail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** حجز الموعد وتغييره وإلغاؤه، ورسالة كل منها إلى الجهة ومدير المشروع. */
class Booking
{
    /**
     * يحجز، أو ينقل موعد العرض القائم. لا شيء إن سبق إلى الوقت غيره.
     *
     * @param  array{name: string, email: string, phone: ?string}  $contact
     */
    public static function save(MeetingOffer $offer, array $contact, string $day, int $hour): ?Meeting
    {
        try {
            [$meeting, $before] = DB::transaction(fn (): array => self::write($offer, $contact, $day, $hour), 3);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        if ($meeting === null || ($before !== null && ! $meeting->wasChanged())) {
            return $meeting;
        }

        // تصحيح البيانات على الموعد نفسه يعيد رسالة التأكيد.
        $event = $before === null || $before->slot === $meeting->slot ? 'booked' : 'moved';
        self::tellOrganisation($meeting, $event);
        self::tellManager($meeting, $event);

        if ($before !== null && $before->manager_id !== $meeting->manager_id) {
            // انتقل المشروع إلى غيره، فيخرج الموعد من تقويم السابق.
            self::tellManager($before->forceFill(['cancelled_at' => now(), 'updated_at' => now()]), 'cancelled');
        }

        return $meeting;
    }

    /** يُغلق الوقت مع الإلغاء، فلا تحجزه جهة أخرى قبل أن يفتحه المدير. */
    public static function cancel(Meeting $meeting, User $by): void
    {
        $meeting = DB::transaction(function () use ($meeting): ?Meeting {
            $current = Meeting::upcoming()->whereKey($meeting->id)->lockForUpdate()->first();

            if ($current !== null) {
                (new Availability($current->manager))->close($current->start()->toDateString(), $current->start()->hour);
                $current->update(['holder' => null, 'slot' => null, 'cancelled_at' => now()]);
            }

            return $current;
        }, 3);

        if ($meeting === null) {
            return;
        }

        self::tellOrganisation($meeting, 'cancelled');

        if (! $by->is($meeting->manager)) {
            self::tellManager($meeting, 'cancelled');
        }
    }

    /**
     * الموعد بعد حفظه، وصورته قبل التغيير إن كان قائمًا.
     *
     * @param  array{name: string, email: string, phone: ?string}  $contact
     * @return array{?Meeting, ?Meeting}
     */
    private static function write(MeetingOffer $offer, array $contact, string $day, int $hour): array
    {
        $current = Meeting::upcoming()->where('holder', $offer->code)->lockForUpdate()->first();
        $slot = $offer->host->id.':'.$day.':'.$hour;

        if ($current?->slot !== $slot && ! in_array($hour, (new Availability($offer->host))->open()[$day] ?? [], true)) {
            return [null, null];
        }

        $before = $current === null ? null : clone $current;
        // اجتماع انتهى لا يمنع حجزًا جديدًا من الرابط نفسه.
        Meeting::where('holder', $offer->code)->when($current, fn ($query) => $query->whereKeyNot($current->id))->update(['holder' => null, 'slot' => null]);
        $meeting = $current ?? new Meeting;
        $meeting->fill([
            ...$offer->names, 'manager_id' => $offer->host->id, 'offer' => $offer->code, 'holder' => $offer->code,
            'contact_name' => $contact['name'], 'contact_email' => $contact['email'], 'contact_phone' => $contact['phone'],
            'locale' => app()->getLocale(), 'starts_at' => MeetingTime::at($day, $hour)->utc(), 'slot' => $slot,
        ])->save();

        return [$meeting, $before];
    }

    private static function tellManager(Meeting $meeting, string $event): void
    {
        Notify::send($meeting->manager, new MeetingMail($meeting, $event, true));
    }

    /** من يحجز لا حساب له، فيُخاطب بالاسم الذي كتبه. */
    private static function tellOrganisation(Meeting $meeting, string $event): void
    {
        $guest = new User(['name' => $meeting->contact_name, 'email' => $meeting->contact_email, 'kind' => 'client']);
        $mail = (new MeetingMail($meeting, $event))->greet($guest);

        defer(fn () => SafeMail::send($meeting->contact_email, $mail, $meeting->locale), always: true);
    }
}
