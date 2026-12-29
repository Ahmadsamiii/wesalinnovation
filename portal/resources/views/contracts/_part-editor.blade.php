{{-- حقول جزء واحد من العقد أو الصيغة: عنوانه وبنوده وجداوله غير المقفلة. $live: حذف البنود وإضافتها. --}}
@php
    $t = fn (string $key, array $with = []): string => __('contracts.ui.draft.'.$key, $with);
    $dir = $locale === 'ar' ? 'rtl' : 'ltr';
    $rows = fn (string $text): int => max(2, (int) ceil(mb_strlen($text) / 75) + substr_count($text, "\n"));
    $article = $part['kind'] === 'article' && $part['number'] !== null;
@endphp
<input type="hidden" name="part" value="{{ $part['key'] }}">
{{-- بصمة النص كما فُتح: لا يُحفظ فوق ما عدّله غيره. --}}
<input type="hidden" name="loaded" value="{{ $loaded }}">
<label class="field">{{ $t('part_title') }}
    <input class="input" name="title" value="{{ old('title', $part['title']) }}" maxlength="200" required lang="{{ $locale }}" dir="{{ $dir }}">
</label>
@foreach ($part['blocks'] as $block)
    @continue($block['type'] === 'slot')
    @if ($block['type'] === 'table')
        @if ($block['locked'] ?? false)
            <p class="alert alert-info">{{ $t('locked_table') }}</p>
            <div class="doc plain" lang="{{ $locale }}" dir="{{ $dir }}">@include('contracts._table', ['unit' => $part['key'].'.'.$block['key']])</div>
        @else
            <div class="cells" lang="{{ $locale }}" dir="{{ $dir }}">
                @foreach ($block['rows'] as $r => $cells)
                    <fieldset>
                        <legend>{{ $t('row', ['number' => $r + 1]) }}</legend>
                        @foreach ($cells as $c => $cell)
                            <label class="field">{{ $block['head'][$c] ?? '' }}
                                <textarea class="input area grow" name="cells[{{ $block['key'] }}][{{ $r }}][{{ $c }}]" rows="1" maxlength="2000">{{ old("cells.{$block['key']}.$r.$c", $cell) }}</textarea>
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach
            </div>
        @endif
    @else
        @php($name = $block['number'] ?? $t($block['type'] === 'heading' ? 'heading' : 'paragraph'))
        <div @class(['clause' => $block['type'] === 'clause'])>
            @if ($block['type'] === 'clause')<bdi aria-hidden="true">{{ $block['number'] }}</bdi>@endif
            <div>
                <textarea class="input area grow" name="blocks[{{ $block['key'] }}]" rows="{{ $rows($block['text']) }}" maxlength="5000" required aria-label="{{ $name }}" lang="{{ $locale }}" dir="{{ $dir }}">{{ old('blocks.'.$block['key'], $block['text']) }}</textarea>
                @if ($live && $article && $block['type'] === 'clause')
                    <label class="check small"><input class="ok" type="checkbox" name="remove[]" value="{{ $block['key'] }}">{{ $t('remove', ['number' => $block['number']]) }}</label>
                @endif
            </div>
        </div>
    @endif
@endforeach
@if ($live && $article)
    <div id="add-clause" hidden>
        <label class="field">{{ $t('add_text') }}
            <textarea class="input area grow" name="add" rows="3" autocomplete="off" maxlength="5000" lang="{{ $locale }}" dir="{{ $dir }}">{{ old('add') }}</textarea>
        </label>
    </div>
    <button type="button" class="lk" data-add-clause><x-icon name="plus" /><span>{{ $t('add') }}</span></button>
@endif
