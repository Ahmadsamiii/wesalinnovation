{{-- ملخص العقد في مجموعات متجاورة، ومع مقدم الخدمة إثباته النظامي لمن يعمل للشركة. --}}
<section class="panel" aria-labelledby="summary-title">
    <x-panel-head icon="list" id="summary-title" :title="__('contracts.ui.summary')" />
    <div class="sheet">
        @foreach ($groups as $group)
            <div>
                <h3>{{ $group['title'] }}</h3>
                <dl>
                    @foreach ($group['rows'] as $row)
                        <div><dt>{{ $row[0] }}</dt><dd>@if ($row[2] ?? false)<bdi dir="ltr">{{ $row[1] }}</bdi>@else{{ \App\Support\Riyal::html($row[1]) }}@endif</dd></div>
                    @endforeach
                    @if ($group['proof'] ?? false)
                        <div><dt>{{ __('engagements.show.proof') }}</dt>
                            <dd>@if ($engagement->proof_path === null)<span class="none">{{ __('engagements.show.proof_none') }}</span>@else<a class="lk" href="{{ route('engagements.proof', $engagement) }}"><x-icon name="down" /><span>{{ __('engagements.show.proof_open') }}</span></a>@endif</dd></div>
                    @endif
                </dl>
            </div>
        @endforeach
    </div>
</section>
