{{-- حقل واحد في نموذج العقد. $field اسمه بنقاط كما في رسائل الخطأ، مثل payments.0.amount. $lines: مربع نص بهذا العدد من الأسطر. --}}
@props(['field', 'label' => null, 'value' => null, 'hint' => null, 'type' => 'text', 'lines' => null, 'max' => null, 'ltr' => false, 'mode' => null, 'money' => false, 'placeholder' => null])
@php
    $name = preg_replace('/\.([^.]+)/', '[$1]', $field);
    $id = 'f-'.str_replace('.', '-', $field);
    $message = $errors->first($field) ?: $errors->first($field.'.*');
    $common = new \Illuminate\View\ComponentAttributeBag([
        'id' => $id, 'name' => $name, 'maxlength' => $max, 'aria-describedby' => $id.'-help', 'aria-invalid' => $message === '' ? null : 'true',
        'dir' => $ltr || $money ? 'ltr' : null, 'inputmode' => $mode ?? ($money ? 'decimal' : null), 'placeholder' => $placeholder, 'autocomplete' => 'off',
    ]);
@endphp
<label {{ $attributes->class(['field']) }}>
    <span>{{ $slot->isEmpty() ? $label : $slot }}</span>
    @if ($lines)
        <textarea {{ $common->merge(['class' => 'input area grow', 'rows' => $lines]) }}>{{ $value }}</textarea>
    @elseif ($money)
        <span class="money"><b role="img" aria-label="{{ __('portal.riyal') }}">{{ \App\Support\Riyal::SIGN }}</b><input {{ $common->merge(['class' => 'input', 'type' => 'text', 'value' => $value]) }}></span>
    @else
        <input {{ $common->merge(['class' => 'input', 'type' => $type, 'value' => $value]) }}>
    @endif
    <span id="{{ $id }}-help">
        @if ($message !== '')
            <small class="alert alert-error"><x-icon name="warn" /><span>{{ $message }}</span></small>
        @elseif ($hint)
            <small class="muted small">{{ $hint }}</small>
        @endif
    </span>
</label>
