{{-- توقيع محفوظ: صورته إن رُفعت، وإلا يُرسم من نقاطه. $strokes وصاحبه $name. --}}
<div class="signed">
@isset($strokes['image'])
    <img src="data:image/png;base64,{{ $strokes['image'] }}" width="{{ (int) $strokes['w'] }}" height="{{ (int) $strokes['h'] }}" alt="{{ __('contracts.ui.sign.image_of', ['name' => $name]) }}">
@else
    <svg viewBox="0 0 {{ (float) $strokes['w'] }} {{ (float) $strokes['h'] }}" role="img" aria-label="{{ __('contracts.ui.sign.image_of', ['name' => $name]) }}">
        <g class="ink" stroke-width="{{ (float) $strokes['width'] }}">
            @foreach ($strokes['lines'] as $line)
                <polyline points="{{ collect($line)->map(fn (array $point): string => (float) $point[0].','.(float) $point[1])->implode(' ') }}{{ count($line) === 1 ? ' '.((float) $line[0][0] + .01).','.(float) $line[0][1] : '' }}" />
            @endforeach
        </g>
    </svg>
@endisset
</div>
