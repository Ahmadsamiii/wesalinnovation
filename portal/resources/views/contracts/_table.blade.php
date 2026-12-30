@php
    $bands = $block['bands'] ?? [];
    $columns = count($block['head']);
    $total = array_sum($block['widths'] ?? []) ?: null;
@endphp
<div class="tw"><table>
    @if ($total)
        <colgroup>@foreach ($block['widths'] as $width)<col width="{{ round($width * 100 / $total) }}%">@endforeach</colgroup>
    @endif
    <thead><tr>@foreach ($block['head'] as $head)<th scope="col">{{ \App\Support\Riyal::html($head, $lang ?? $locale) }}</th>@endforeach</tr></thead>
    <tbody>
        @foreach ($block['rows'] as $r => $cells)
            @php($band = in_array($r, $bands, true))
            <tr @class(['band' => $band])>
                @foreach ($cells as $c => $cell)
                    <td data-u="{{ $unit }}.r{{ $r }}.c{{ $c }}" data-row="{{ $r + 1 }}" @if ($band && $c === 0 && $columns > count($cells)) colspan="{{ $columns - count($cells) + 1 }}" @endif
                        @if (! $band && $columns > 2) data-h="{{ $block['head'][$c] ?? '' }}" @endif @class(['k' => ! $band && $c === 0 && $columns === 2])>{{ App\Support\Contracts\Blanks::html($cell, $lang ?? $locale) }}</td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table></div>
