{{-- رأس البطاقة: أيقونة وعنوان ووصف قصير، وفي طرفه ما يخصها من حالة أو زر. --}}
@props(['icon', 'title', 'id' => null, 'about' => null, 'count' => null])
<div {{ $attributes->class('ph') }}>
    <span class="ph-icon"><x-icon :name="$icon" /></span>
    <div class="ph-text">
        <h2 @if ($id) id="{{ $id }}" @endif>{{ $title }}@if ($count !== null) <span class="ph-count">{{ $count }}</span>@endif</h2>
        @if ($about)<p>{{ $about }}</p>@endif
    </div>
    @if (! $slot->isEmpty())<div class="ph-end">{{ $slot }}</div>@endif
</div>
