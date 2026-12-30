{{-- الحالة بأيقونة ونص ولون، فلا يُعتمد على اللون وحده. --}}
@props(['of', 'text'])
@php([$look, $icon] = match ($of) {
    'done', 'approved', 'paid' => ['ok', 'check'],
    'review', 'open', 'due' => ['wait', 'clock'],
    'doing', 'ready' => ['now', $of === 'ready' ? 'doc' : 'clock'],
    'changes' => ['fix', 'pen'],
    default => ['off', 'dash'],
})
<span class="state state-{{ $look }}"><x-icon :name="$icon" />{{ $text }}</span>
