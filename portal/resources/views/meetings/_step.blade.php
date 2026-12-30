{{-- رأس الخطوة: رقمها، أو علامة صح بعد إتمامها. --}}
<div class="mt-step">
    <span @class(['mt-number', 'done' => $done])>@if ($done)<x-icon name="check" />@else{{ $number }}@endif</span>
    <div>
        <h2 id="{{ $id }}">{{ $title }}</h2>
        <p class="muted">{{ $about }}</p>
    </div>
</div>
