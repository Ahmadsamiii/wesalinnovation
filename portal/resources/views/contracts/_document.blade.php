{{--
    نص العقد كاملًا. لكل نص رقمه في data-u ليُعرف موضع الملاحظة، ولا يُكتب داخل العنصر
    غير النص نفسه لأن المواضع تُحسب بعدد أحرفه. $annotate: يظهر زر الملاحظة على العناوين.
--}}
@php
    $lang = $document['locale'];
    $say = fn (string $key, array $with = []): string => __('contracts.ui.review.'.$key, $with, $lang);
    $annotate ??= false;
    $subject = $contract ?? $engagement ?? null;
    $mark = $subject === null ? null : App\Support\Verification\Mark::of($subject, $lang, App\Support\Verification\Mark::numberOf($subject));
    $gaps = fn (string $text, string $unit = '') => App\Support\Contracts\Blanks::html($text, $lang, $unit);
@endphp
<article class="doc" id="doc" lang="{{ $lang }}" dir="{{ $lang === 'ar' ? 'rtl' : 'ltr' }}" aria-label="{{ __('contracts.ui.review.text') }}" data-say="{{ __('contracts.server.text.blank', [], $lang) }}">
    <div class="doc-head">
        <div class="dh-text">
            <h2><span class="signs" aria-hidden="true"><i class="sl"></i><i class="bx"></i></span><span>{{ $document['name'] }}</span></h2>
            <p class="pj"><small>{{ $say('project') }}</small><span>{{ $gaps($document['project']) }}</span></p>
        </div>
        @if ($mark !== null)
            <div class="dh-mark" role="group" aria-label="{{ __('verify.title', [], $lang) }}">
                <a class="qr" href="{{ $mark['url'] }}" aria-label="{{ __('verify.title', [], $lang) }}">{!! App\Support\QrCode::svg($mark['url']) !!}</a>
                @php($size = App\Support\Verification\Mark::sizes($mark, $lang))
                <svg class="mk-line mk-no" width="96" height="19" viewBox="0 0 96 19" role="img" aria-label="{{ $mark['number'] }}"><text x="48" y="14" text-anchor="middle" font-size="{{ $size['number'] }}" textLength="96" lengthAdjust="spacingAndGlyphs">{{ $mark['number'] }}</text></svg>
                <svg class="mk-line mk-date" width="96" height="19" viewBox="0 0 96 19" role="img" aria-label="{{ $mark['date'] }}"><text x="48" y="14" text-anchor="middle" font-size="{{ $size['date'] }}" textLength="96" lengthAdjust="spacingAndGlyphs">{{ $mark['date'] }}</text></svg>
            </div>
        @endif
    </div>
    <h3><i class="sl" aria-hidden="true"></i><i class="bx" aria-hidden="true"></i><span class="ti">{{ $say('data') }}</span></h3>
    <div class="tw"><table><tbody>
        @foreach ($document['summary'] as [$label, $value])
            <tr><td class="k">{{ $label }}</td><td>{{ $gaps((string) $value) }}</td></tr>
        @endforeach
    </tbody></table></div>
    @foreach ($document['parts'] as $part)
        @if ($part['kind'] === 'annex' && ! ($signed ?? false))
            @php($signed = true)
            @include('contracts._agreed')
        @endif
        @php($place = $part['number'] === null ? $part['title'] : __('contracts.ui.review.'.$part['kind'], ['number' => $part['number']]))
        <section class="{{ $part['kind'] }}" data-part="{{ $part['key'] }}" data-place="{{ $place }}">
            <h3>
                <i class="sl" aria-hidden="true"></i>
                <span class="bx">@if ($part['number'] !== null)<b>{{ $say($part['kind'], ['number' => $part['number']]) }}</b>@endif</span>
                <span class="ti" data-u="{{ $part['key'] }}">{{ $gaps($part['title']) }}</span>
                @if ($annotate)
                    <button type="button" class="nb" data-note-on="{{ $part['key'] }}" aria-label="{{ __('contracts.ui.review.on_title', ['title' => $part['title']]) }}"><x-icon name="note" /></button>
                @endif
            </h3>
            @foreach ($part['blocks'] as $block)
                @php($unit = $part['key'].'.'.$block['key'])
                @switch($block['type'])
                    @case('text')
                        <p class="p" data-u="{{ $unit }}">{{ $gaps($block['text'], $unit) }}</p>
                        @break
                    @case('heading')
                        <h4 data-u="{{ $unit }}">{{ $gaps($block['text']) }}</h4>
                        @break
                    @case('clause')
                        <div class="c"><bdi>{{ $block['number'] }}</bdi><span data-u="{{ $unit }}" data-clause="{{ $block['number'] }}">{{ $gaps($block['text']) }}</span></div>
                        @break
                    @case('table')
                        @include('contracts._table')
                        @break
                @endswitch
            @endforeach
        </section>
    @endforeach
    @if (! ($signed ?? false))
        @include('contracts._agreed')
    @endif
</article>
