{{-- مهلة الرد في البريد: جداول وألوان صريحة تقبلها كل البرامج. الرسالة لا تعدّ، فتحمل التاريخ ويوم الحساب. --}}
@php
    $last = $window->state === 'last';
    [$ground, $strong, $soft, $rail, $tile] = $last
        ? ['#20134f', '#ffcb6b', '#e4dcf8', '#5b4a72', '#3a2a63']
        : ['#5039a8', '#ffffff', '#efe9fc', '#8c7cc9', '#412c92'];
    $say = fn (string $size, string $color, string $more = ''): string => $sans.';font-size:'.$size.';color:'.$color.';'.$more;
@endphp
<table role="presentation" class="{{ $last ? 'count-last' : 'count' }}" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}" bgcolor="{{ $ground }}" style="margin:8px 0 18px;background:{{ $ground }};{{ $last ? '' : 'background-image:linear-gradient(90deg,#814fc3,#5039a8,#282692);' }}border-radius:16px">
<tr><td class="count-pad" dir="{{ $dir }}" style="padding:20px 22px 0">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}">
<tr>
<td{!! $last ? ' class="count-tile"' : '' !!} width="92" valign="middle" align="center" bgcolor="{{ $tile }}" style="width:92px;padding:10px 4px 11px;background:{{ $tile }};border-radius:14px;text-align:center">
<p style="margin:0;{{ $say('38px', $strong, 'font-weight:700;line-height:1.15;text-align:center') }}">{{ $last ? $window->date('D') : $window->left }}</p>
<p style="margin:2px 0 0;{{ $say('13px', $soft, 'font-weight:700;line-height:1.5;text-align:center') }}">{{ $last ? $window->date('MMMM') : trans_choice('projects.window.mail_unit', $window->left) }}</p>
</td>
<td width="16" style="width:16px;font-size:1px;line-height:1px">&nbsp;</td>
<td valign="middle" align="{{ $side }}" style="text-align:{{ $side }}">
<p style="margin:0;{{ $say('18px', $strong, 'font-weight:700;line-height:1.6;text-align:'.$side) }}">{{ $window->headline() }}</p>
<p style="margin:2px 0 0;{{ $say('13px', $soft, 'line-height:1.8;text-align:'.$side) }}">{{ __('projects.window.until') }}: <span style="font-weight:700;color:#ffffff">{{ $window->date() }}</span>{{ __('projects.window.until_end') }}</p>
</td>
</tr>
</table>
</td></tr>
<tr><td class="count-pad" dir="{{ $dir }}" style="padding:18px 22px 0">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}" style="table-layout:fixed">
<tr>
@foreach ($window->days() as $i => $day)
@if ($i > 0)
<td width="8" style="width:8px;font-size:1px;line-height:1px">&nbsp;</td>
@endif
@php($on = $day['state'] !== 'next')
<td valign="top" align="{{ $side }}" style="text-align:{{ $side }}">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td height="6" bgcolor="{{ $on ? $strong : $rail }}" style="height:6px;font-size:6px;line-height:6px;background:{{ $on ? $strong : $rail }};border-radius:6px">&nbsp;</td></tr></table>
<p style="margin:7px 0 0;{{ $say('13px', '#ffffff', 'font-weight:700;line-height:1.5;text-align:'.$side) }}">{{ $window->date('dddd', $day['date']) }}</p>
<p style="margin:0;{{ $say('12px', $soft, 'line-height:1.6;text-align:'.$side) }}">{{ $window->date('D MMMM', $day['date']) }}</p>
<p style="margin:0;{{ $say('12px', $day['state'] === 'now' ? $strong : $soft, 'line-height:1.6;text-align:'.$side.($day['state'] === 'now' ? ';font-weight:700' : '')) }}">{{ __('projects.window.day.'.$day['state']) }}</p>
</td>
@endforeach
</tr>
</table>
</td></tr>
<tr><td class="count-pad" dir="{{ $dir }}" align="{{ $side }}" style="padding:14px 22px 18px;text-align:{{ $side }}">
<p style="margin:0;{{ $say('13px', '#ffffff', 'font-weight:700;line-height:1.8;text-align:'.$side) }}">{{ __('projects.window.rule') }}</p>
<p style="margin:0;{{ $say('12px', $soft, 'line-height:1.8;text-align:'.$side) }}">{{ __('projects.window.mail_sent', ['date' => $window->date('dddd D MMMM YYYY', \App\Support\Projects\WorkingDays::today())]) }}</p>
</td></tr>
</table>
