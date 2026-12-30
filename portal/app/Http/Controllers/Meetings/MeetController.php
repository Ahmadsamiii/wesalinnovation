<?php

namespace App\Http\Controllers\Meetings;

use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Support\Meetings\Availability;
use App\Support\Meetings\Booking;
use App\Support\Meetings\MeetingOffer;
use App\Support\Meetings\MeetingTime;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

/** صفحة تحديد موعد الاجتماع، يفتحها من عنده رابط العرض الموقّع بلا حساب. */
class MeetController extends Controller
{
    /** ما يتغير في الرابط أثناء الاختيار، فلا يدخل في التوقيع. */
    public const CHOICES = ['day', 'time', 'page', 'change'];

    /** عدد الأيام المعروضة في المرة الواحدة. */
    private const DAYS = 10;

    public function show(Request $request, string $offer): Response
    {
        $link = $this->link($request, $offer);

        if ($link === null) {
            return response()->view('meetings.closed', status: 403);
        }

        $current = Meeting::current($link->code);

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

        [$day, $hour] = [$this->text($request, 'day'), (int) $this->text($request, 'time')];
        $typed = ['name' => $this->text($request, 'name'), 'email' => $this->text($request, 'email'), 'phone' => $this->text($request, 'phone')];
        $validator = $this->validator($typed);

        if ($validator->fails()) {
            return redirect()->to($this->page($request, ['day' => $day, 'time' => $hour, 'change' => 1]).'#confirm')->withErrors($validator)->withInput($typed);
        }

        if (Booking::save($link, $validator->validated() + ['phone' => null], $day, $hour) === null) {
            return redirect()->to($this->page($request, ['day' => $day, 'change' => 1]).'#times')->with('error', __('meetings.taken'))->withInput($typed);
        }

        return redirect()->to($this->page($request, []));
    }

    private function link(Request $request, string $offer): ?MeetingOffer
    {
        return $request->hasValidSignatureWhileIgnoring(self::CHOICES) ? MeetingOffer::find($offer) : null;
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
        $open = (new Availability($link->host))->open();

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
     * @param  array{name: string, email: string, phone: string}  $typed
     */
    private function validator(array $typed): ValidatorContract
    {
        $phone = strtr($typed['phone'], array_combine(preg_split('//u', '٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY), range(0, 9)));

        return Validator::make(['phone' => preg_replace('/[\s\-]+/', '', $phone) ?: null] + $typed, [
            'name' => ['required', 'string', 'max:100', 'not_regex:/[\x00-\x1F<>]|:\/\//'],
            'email' => ['required', 'string', 'max:255', 'regex:/\A[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)+\z/'],
            'phone' => ['nullable', 'string', 'regex:/\A\+?[0-9]{8,15}\z/'],
        ], ['phone.regex' => __('meetings.phone_error')]);
    }
}
