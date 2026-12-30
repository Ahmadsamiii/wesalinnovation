{{-- بيانات الجهة كما أرسلها العميل. $file: هل يُعرض رابط السند. --}}
@php
    $comma = __('contracts.ui.details.comma');
    $pair = fn (?string $first, ?string $second): string => implode($comma, array_filter([$first, $second]));
    $same = $details->same_person;
@endphp
<dl class="rows">
    <div><dt>{{ __('contracts.ui.details.entity_name') }}</dt><dd>{{ $details->entity_name }}</dd></div>
    <div><dt>{{ __('contracts.ui.details.license') }}</dt><dd>{{ $details->license }}</dd></div>
    <div><dt>{{ __('contracts.ui.details.address') }}</dt><dd>{{ $details->address }}</dd></div>
    <div><dt>{{ __('contracts.ui.details.signatory_short') }}</dt><dd>{{ $pair($same ? $details->rep_name : $details->signatory_name, $details->signatory_title) }}</dd></div>
    <div><dt>{{ __('contracts.ui.details.auth_type') }}</dt>
        <dd>@if ($details->auth_type){{ __('contracts.ui.details.auth_line', [
            'type' => __('contracts.server.auth_types.'.$details->auth_type),
            'number' => $details->auth_number,
            'date' => $details->auth_date?->locale(app()->getLocale())->isoFormat('D MMMM YYYY'),
        ]) }}@endif</dd></div>
    <div><dt>{{ __('contracts.ui.details.signatory_contact') }}</dt>
        <dd><bdi dir="ltr">{{ $same ? $details->rep_email : $details->signatory_email }}</bdi><br><bdi dir="ltr">{{ $same ? $details->rep_phone : $details->signatory_phone }}</bdi></dd></div>
    <div><dt>{{ __('contracts.ui.details.rep_short') }}</dt>
        <dd>{{ $details->rep_name }}<br><bdi dir="ltr">{{ $details->rep_email }}</bdi><br><bdi dir="ltr">{{ $details->rep_phone }}</bdi></dd></div>
</dl>
@if ($role !== 'owner')
    @include('contracts._seal-seen')
@endif
@if ($details->auth_path)
    <a class="pill" href="{{ route('contract.authorization', $project) }}"><x-icon name="down" /><span>{{ __('contracts.ui.details.download') }}</span></a>
@endif
