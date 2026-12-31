{{-- نموذج عقد الخدمات في صفحة واحدة. ما يتبع الفرد أو المنشأة، أو التنفيذ أو الدعم، يظهر ويختفي بالتنسيق وحده بلا برمجة. --}}
@php
    $t = fn (string $key, array $with = []): string|array => __('engagements.ui.form.'.$key, $with);
    $f = fn (string $key): string => __('engagements.server.fields.'.$key);
@endphp
@if ($returned)
    <div class="alert alert-info" role="status"><x-icon name="note" /><p><strong>{{ $t('returned') }}</strong><span class="lined said" dir="auto">{{ $returned }}</span></p></div>
@endif
@if ($missing === null)
    <p class="muted">{{ $t('about') }}</p>
@elseif ($missing === [])
    <p class="alert alert-success"><x-icon name="check" /><span>{{ $t('complete') }}</span></p>
@else
    <details class="panel gaps">
        <summary><x-icon name="list" /><strong>{{ $t('missing') }}</strong><span class="ph-count">{{ count($missing) }}</span><x-icon name="chevron" /></summary>
        <ul>
            @foreach ($missing as $gap)
                <li>@if ($gap['field'] === 'text'){{ $gap['text'] }}@else<a href="#f-{{ str_replace('.', '-', $gap['field']) }}">{{ $gap['text'] }}</a>@endif</li>
            @endforeach
        </ul>
    </details>
@endif
<form class="eng" id="engagement-form" method="post" enctype="multipart/form-data" novalidate @if ($retry) data-unsaved @endif
      action="{{ $engagement === null ? route('engagements.store', $project) : route('engagements.update', $engagement) }}">
    @csrf
    @if ($engagement)
        <input type="hidden" name="step" value="{{ $engagement->step }}">
        <input type="hidden" name="version" value="{{ $engagement->current_version_id }}">
    @endif
    @include('engagements._form-provider')
    @include('engagements._form-services')
    @include('engagements._form-payments')
    @include('engagements._form-terms')
    <div class="eng-bar">
        <span class="eng-unsaved" role="status" data-unsaved-note data-text="{{ $t('unsaved') }}"></span>
        <button class="button secondary" name="then" value="save"><x-icon name="save" /><span>{{ $t('save') }}</span></button>
        <button class="button primary" name="then" value="preview"><x-icon name="eye" /><span>{{ $t('preview') }}</span></button>
    </div>
</form>
<script type="application/json" id="engagement-proposals">@json($proposals)</script>
@include('contracts._leave', ['live' => false, 'about' => $t('leave_about')])
