{{-- بيانات الجهة كما أرسلها العميل، مجموعة لكل طرف. وما يُمرر في $actions يظهر مع زر التحميل في آخر البطاقة. --}}
@php
    $t = fn (string $key, array $with = []): string => __('contracts.ui.details.'.$key, $with);
    $same = $details->same_person;
    $authority = $details->auth_type ? $t('auth_line', [
        'type' => __('contracts.server.auth_types.'.$details->auth_type), 'number' => $details->auth_number,
        'date' => $details->auth_date?->locale(app()->getLocale())->isoFormat('D MMMM YYYY'),
    ]) : null;
    // الثالث: هل تُكتب القيمة من اليسار، كالبريد والجوال.
    $groups = [
        'group_entity' => [['name_short', $details->entity_name], ['license_short', $details->license], ['address', $details->address]],
        'signatory_short' => [
            ['name_short', $same ? $details->rep_name : $details->signatory_name], ['position', $details->signatory_title], ['auth_type', $authority],
            ['email_short', $same ? $details->rep_email : $details->signatory_email, true], ['phone_short', $same ? $details->rep_phone : $details->signatory_phone, true],
        ],
        'rep_short' => [['name_short', $details->rep_name], ['email_short', $details->rep_email, true], ['phone_short', $details->rep_phone, true]],
    ];
@endphp
<div class="sheet">
    @foreach ($groups as $group => $rows)
        <div>
            <h3>{{ $t($group) }}</h3>
            <dl>
                @foreach ($rows as $row)
                    <div><dt>{{ $t($row[0]) }}</dt>
                        <dd>@if (blank($row[1]))<span class="none">{{ $t('missing') }}</span>@elseif ($row[2] ?? false)<bdi dir="ltr">{{ $row[1] }}</bdi>@else{{ $row[1] }}@endif</dd></div>
                @endforeach
            </dl>
        </div>
    @endforeach
</div>
@if ($role !== 'owner')
    @include('contracts._seal-seen')
@endif
@if ($details->auth_path || ! empty($action))
    <div class="ends">
        @if ($details->auth_path)
            <a class="pill" href="{{ route('contract.authorization', $project) }}"><x-icon name="down" /><span>{{ $t('download') }}</span></a>
        @endif
        @if (! empty($action))
            @include('contracts._ask', $action + ['look' => 'pill'])
        @endif
    </div>
@endif
