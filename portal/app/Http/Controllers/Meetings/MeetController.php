<?php

namespace App\Http\Controllers\Meetings;

use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Support\Meetings\Availability;
use App\Support\Meetings\Booking;
use App\Support\Meetings\Guests;
use App\Support\Meetings\MeetingOffer;
use App\Support\Meetings\MeetingTime;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** صفحة تحديد موعد الاجتماع، يفتحها من عنده رابط العرض الموقّع بلا حساب. */
class MeetController extends Controller
{
    /** ما يتغير في الرابط أثناء الاختيار، فلا يدخل في التوقيع. */
    public const CHOICES = ['day', 'time', 'page', 'change'];

    /** عدد الأيام المعروضة في المرة الواحدة. */
    private const DAYS = 10;

    /** من يُدعى مع من حجز من الصفحة: شخص واحد، ويُدعى غيره بعد الحجز. */
    public const GUESTS = Booking::GUESTS;

    public function show(Request $request, string $offer): Response
    {
        $link = $this->link($request, $offer);

        if ($link === null) {
            return response()->view('meetings.closed', status: 403);
        }

        $current = Meeting::current($link->code, $link->kind);

        if ($current !== null && ! $request->boolean('change')) {
            return response()->view('meetings.booked', ['offer' => $link, 'meeting' => $current]);
        }

        return response()->view('meetings.book', ['offer' => $link, 'current' => $current] + $this->choice($request, $link, $current));
    }

    public function store(Request $request, string $offer): RedirectResponse|Response
    {
        $link = $this->link($request, $offer);

        if ($link === null) {
            return response()->view('meetings.closed', status: 403);
        }

        if ($request->has('invite')) {
            return $this->invite($request, $link);
        }

        [$day, $hour] = [$this->text($request, 'day'), (int) $this->text($request, 'time')];
        $known = $link->contact();
        $typed = $known !== null ? ['name' => $known['name'], 'email' => $known['email'], 'phone' => ''] : ['name' => $this->text($request, 'name'), 'email' => $this->text($request, 'email'), 'phone' => $this->text($request, 'phone')];
        $guests = $link->isKickoff() ? $this->guests($request) : [];
        $validator = $this->validator($typed, $guests, $known !== null);

        if ($validator->fails()) {
            return redirect()->to($this->page($request, ['day' => $day, 'time' => $hour, 'change' => 1]).'#confirm')->withErrors($validator)->withInput($typed + ['guests' => $guests]);
        }

        if (Booking::save($link, $validator->validated() + ['phone' => null, 'guests' => []], $day, $hour) === null) {
            return redirect()->to($this->page($request, ['day' => $day, 'change' => 1]).'#times')->with('error', __('meetings.taken'))->withInput($typed + ['guests' => $guests]);
        }

        return redirect()->to($this->page($request, []));
    }

    /** يدعو صاحب الحجز شخصًا إلى اجتماع الانطلاق القائم من صفحته، في أي وقت قبل الاجتماع. */
    private function invite(Request $request, MeetingOffer $link): RedirectResponse
    {
        $meeting = $link->isKickoff() ? Meeting::current($link->code, 'kickoff') : null;
        $typed = ['name' => $this->text($request, 'name'), 'email' => mb_strtolower($this->text($request, 'email'))];
        $validator = Validator::make($typed, ['name' => ['required', 'string', 'max:60', ...Guests::NAME], 'email' => ['required', 'string', 'max:255', Guests::EMAIL]], [], ['name' => __('meetings.guests.name'), 'email' => __('meetings.guests.email')]);

        if ($meeting === null || $validator->fails()) {
            return redirect()->to($this->page($request, []))->withErrors($validator)->withInput($typed + ['invite' => 1]);
        }

        $done = Booking::invite($meeting, $link->contact()['titled'] ?? $meeting->contact_name, $typed['name'], $typed['email']);

        return redirect()->to($this->page($request, []))->with($done === 'sent' ? 'notice' : 'error', __('meetings.invite.'.$done));
    }

    private function link(Request $request, string $offer): ?MeetingOffer
    {
        if (! $request->hasValidSignatureWhileIgnoring(self::CHOICES)) {
            return null;
        }

        // اجتماع الانطلاق له مساره، ورمزه رمز عرض مشروعه نفسه.
        return $request->route('kickoff') === true ? MeetingOffer::kickoff($offer) : MeetingOffer::find($offer);
    }

    /**
     * الأيام المتاحة، وما اختير منها إلى الآن.
     *
     * @return array<string, mixed>
     */
    private function choice(Request $request, MeetingOffer $link, ?Meeting $current): array
    {
        $open = $this->open($link, $current);
        $day = $this->text($request, 'day');
        $hours = $open[$day] ?? [];
        $time = in_array($request->integer('time'), $hours, true) ? $request->integer('time') : null;
        $pages = max(1, (int) ceil(count($open) / self::DAYS));
        $at = $hours === [] ? 0 : intdiv((int) array_search($day, array_keys($open), true), self::DAYS);
        $page = $request->has('page') ? min($pages - 1, max(0, $request->integer('page'))) : $at;

        return [
            'days' => array_keys(array_slice($open, $page * self::DAYS, self::DAYS, true)),
            'page' => $page, 'pages' => $pages,
            'day' => $hours === [] ? null : $day, 'hours' => $hours,
            'start' => $time === null ? null : MeetingTime::at($day, $time),
            'to' => fn (array $choice): string => $this->page($request, $choice + ($request->boolean('change') ? ['change' => 1] : [])),
        ];
    }

    /**
     * المتاح، ومعه وقت الموعد القائم نفسه لتُصحح بياناته.
     *
     * @return array<string, list<int>>
     */
    private function open(MeetingOffer $link, ?Meeting $current): array
    {
        $open = (new Availability($link->host, $link->until()))->open();

        if ($current?->manager_id === $link->host->id) {
            $day = $current->start()->toDateString();
            $open[$day] = [...$open[$day] ?? [], $current->start()->hour];
            sort($open[$day]);
            ksort($open);
        }

        return $open;
    }

    /**
     * الرابط الموقّع نفسه بهذه الاختيارات وحدها.
     *
     * @param  array<string, string|int>  $choice
     */
    private function page(Request $request, array $choice): string
    {
        return $request->url().'?'.http_build_query(array_diff_key($request->query(), array_flip(self::CHOICES)) + $choice);
    }

    /** نص الحقل، وما أُرسل على غير شكله يُعد فارغًا. */
    private function text(Request $request, string $field): string
    {
        $value = $request->input($field);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * المدعوون من الحقول، بمفتاح كل صف كما كُتب. الصف الفارغ يُترك.
     *
     * @return array<int, array{name: string, email: string}>
     */
    private function guests(Request $request): array
    {
        $rows = [];

        foreach (range(0, self::GUESTS - 1) as $i) {
            $row = ['name' => $this->text($request, "guests.$i.name"), 'email' => mb_strtolower($this->text($request, "guests.$i.email"))];

            if ($row['name'] !== '' || $row['email'] !== '') {
                $rows[$i] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param  array{name: string, email: string, phone: string}  $typed
     * @param  array<int, array{name: string, email: string}>  $guests
     */
    private function validator(array $typed, array $guests, bool $known = false): ValidatorContract
    {
        $phone = strtr($typed['phone'], array_combine(preg_split('//u', '٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY), range(0, 9)));

        $email = Guests::EMAIL;
        $name = ['string', 'max:100', ...Guests::NAME];

        // بيانات المفوّض من حسابه، فلا تُراجع كما يُراجع ما يكتبه الزائر.
        $own = $known ? ['name' => ['required'], 'email' => ['required'], 'phone' => ['nullable']] : [
            'name' => ['required', ...$name],
            'email' => ['required', 'string', 'max:255', $email],
            'phone' => ['nullable', 'string', 'regex:/\A\+?[0-9]{8,15}\z/'],
        ];

        return Validator::make(['phone' => preg_replace('/[\s\-]+/', '', $phone) ?: null, 'guests' => $guests] + $typed, $own + [
            'guests.*.name' => ['required', ...$name, 'max:60'],
            'guests.*.email' => ['required', 'string', 'max:255', $email, 'distinct', Rule::notIn([mb_strtolower($typed['email'])])],
        ], [
            'phone.regex' => __('meetings.phone_error'),
            'guests.*.name.required' => __('meetings.guests.incomplete'), 'guests.*.email.required' => __('meetings.guests.incomplete'),
            'guests.*.email.distinct' => __('meetings.guests.repeated'), 'guests.*.email.not_in' => __('meetings.guests.same'),
        ], ['guests.*.name' => __('meetings.guests.name'), 'guests.*.email' => __('meetings.guests.email')]);
    }
}
