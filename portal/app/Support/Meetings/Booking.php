<?php

namespace App\Support\Meetings;

use App\Mail\MeetingMail;
use App\Models\Meeting;
use App\Models\User;
use App\Support\Contracts\ContractAccess;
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
     * @param  array{name: string, email: string, phone: ?string, guests?: list<array{name: string, email: string}>}  $contact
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
        self::tellOrganisation($meeting, $event, $before);
        self::tellManager($meeting, $event);

        if ($before !== null && $before->manager_id !== $meeting->manager_id) {
            // انتقل المشروع إلى غيره، فيخرج الموعد من تقويم السابق.
            self::tellManager($before->forceFill(['cancelled_at' => now(), 'updated_at' => now()]), 'cancelled');
        }

        return $meeting;
    }

    /** أكثر من يُدعى إلى اجتماع واحد، من حجزه ومن المدير. */
    public const GUESTS = 8;

    /**
     * يدعو المدير أو المالك شخصًا إلى اجتماع قائم، فتصله دعوة وحده. 'sent' أو 'known' إن كان مدعوًا من قبل أو هو من حجز، أو 'full'.
     */
    public static function invite(Meeting $meeting, string $by, string $name, string $email): string
    {
        $email = mb_strtolower($email);
        $result = DB::transaction(function () use ($meeting, $by, $name, $email): string {
            $current = Meeting::upcoming()->whereKey($meeting->id)->lockForUpdate()->first();
            $guests = $current?->guests ?? [];

            if ($current === null || mb_strtolower($current->contact_email) === $email || in_array($email, array_column($guests, 'email'), true)) {
                return 'known';
            }

            if (count($guests) >= self::GUESTS) {
                return 'full';
            }

            $current->update(['guests' => [...$guests, ['name' => $name, 'email' => $email, 'by' => $by]]]);

            return 'sent';
        }, 3);

        if ($result === 'sent') {
            $fresh = Meeting::findOrFail($meeting->id);
            self::tell($fresh, 'booked', ['name' => $name, 'email' => $email, 'invited' => true, 'by' => $by]);
        }

        return $result;
    }

    /** يُغلق الوقت مع الإلغاء، فلا تحجزه جهة أخرى قبل أن يفتحه المدير. */
    public static function cancel(Meeting $meeting, User $by): void
    {
        $meeting = DB::transaction(function () use ($meeting): ?Meeting {
            $current = Meeting::upcoming()->whereKey($meeting->id)->lockForUpdate()->first();

            if ($current !== null) {
                (new Availability($current->manager))->close($current->start()->toDateString(), $current->start()->hour);
                $current->update(['holder' => null, 'slot' => null, 'cancelled_at' => now()]);

                if ($current->isKickoff()) {
                    Kickoff::clear($current->offer);
                }
            }

            return $current;
        }, 3);

        if ($meeting === null) {
            return;
        }

        self::tellOrganisation($meeting, 'cancelled');
        // بريد المدعوين لا يبقى بعد إلغاء اجتماعهم.
        Meeting::whereKey($meeting->id)->toBase()->update(['guests' => null]);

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
        $current = Meeting::upcoming()->where('holder', $offer->code)->where('kind', $offer->kind)->lockForUpdate()->first();
        $slot = $offer->host->id.':'.$day.':'.$hour;

        if ($current?->slot !== $slot && ! in_array($hour, (new Availability($offer->host, $offer->until()))->open()[$day] ?? [], true)) {
            return [null, null];
        }

        $before = $current === null ? null : clone $current;
        // اجتماع انتهى لا يمنع حجزًا جديدًا من الرابط نفسه.
        Meeting::where('holder', $offer->code)->where('kind', $offer->kind)->when($current, fn ($query) => $query->whereKeyNot($current->id))->update(['holder' => null, 'slot' => null, 'guests' => null]);
        $meeting = $current ?? new Meeting;
        $meeting->fill([
            ...$offer->names, 'manager_id' => $offer->host->id, 'offer' => $offer->code, 'kind' => $offer->kind, 'holder' => $offer->code,
            'contact_name' => $contact['name'], 'contact_email' => $contact['email'], 'contact_phone' => $contact['phone'],
            // من دعاهم المدير أو المالك من الصفحة يبقون إن نُقل الموعد.
            'guests' => [...($contact['guests'] ?? []), ...array_filter($current?->guests ?? [], fn (array $guest): bool => isset($guest['by']))],
            'locale' => app()->getLocale(), 'starts_at' => MeetingTime::at($day, $hour)->utc(), 'slot' => $slot,
        ]);

        // موعد جديد يعني تذكيرين جديدين.
        if ($meeting->isDirty('slot')) {
            $meeting->fill(['remind_morning_at' => null, 'remind_hour_at' => null]);
        }

        $meeting->save();

        if ($offer->isKickoff()) {
            Kickoff::set($offer->code, $meeting->start()->toDateString(), $meeting->start()->hour);
        }

        return [$meeting, $before];
    }

    private static function tellManager(Meeting $meeting, string $event): void
    {
        Notify::send($meeting->manager, new MeetingMail($meeting, $event, true));

        // اجتماع الانطلاق يصل تأكيد موعده المدير التنفيذي أيضًا.
        if ($meeting->isKickoff() && in_array($event, ['booked', 'moved'], true)) {
            foreach (ContractAccess::ceo()->reject(fn (User $ceo): bool => $ceo->is($meeting->manager)) as $ceo) {
                Notify::send($ceo, new MeetingMail($meeting, $event, true));
            }
        }
    }

    /** من يحجز لا حساب له، فيُخاطب بالاسم الذي كتبه. */
    public static function tellOrganisation(Meeting $meeting, string $event, ?Meeting $before = null): void
    {
        $was = array_column($before?->guests ?? [], 'email');

        foreach ($meeting->recipients() as $to) {
            // من كان مدعوًا ولم يتغير شيء في وقت الاجتماع لا تصله رسالة جديدة، فلا يُغرق أحد بتكرار تصحيح البيانات.
            if ($to['invited'] && in_array($to['email'], $was, true) && $event !== 'moved') {
                continue;
            }

            self::tell($meeting, $to['invited'] && ! in_array($to['email'], $was, true) && $before !== null ? 'booked' : $event, $to);
        }

        // من حُذف من المدعوين يُحذف الموعد من تقويمه.
        foreach ($before?->recipients() ?? [] as $gone) {
            if ($gone['invited'] && ! in_array($gone['email'], array_column($meeting->guests ?? [], 'email'), true)) {
                self::tell($before->forceFill(['cancelled_at' => now(), 'updated_at' => now()]), 'cancelled', $gone);
            }
        }
    }

    /**
     * @param  array{name: string, email: string, invited: bool, by: ?string}  $to
     */
    private static function tell(Meeting $meeting, string $event, array $to): void
    {
        $guest = new User(['name' => $to['name'], 'email' => $to['email'], 'kind' => 'client']);
        $mail = (new MeetingMail($meeting, $event, false, $to['by']))->greet($guest);

        defer(fn () => SafeMail::send($to['email'], $mail, $meeting->locale), always: true);
    }
}
