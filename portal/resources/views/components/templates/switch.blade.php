{{-- مفتاح إيقاف وتشغيل: زر يرسل الحال المطلوبة، فلا يحتاج سكربت. ask: نافذة تأكيد قبل الإيقاف. --}}
@props(['action', 'on', 'label' => null, 'text' => null, 'ask' => null, 'disabled' => false])
<form method="post" action="{{ $action }}" {{ $attributes->class('sw-form') }}>
    @csrf
    <input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
    {{ $slot }}
    <button class="sw" @if ($ask && $on) type="button" popovertarget="{{ $ask }}" @endif role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" @if ($label) aria-label="{{ $label }}" @endif @disabled($disabled)><i></i>{{ $text }}</button>
</form>
