{{-- حقول جزء واحد من العقد أو الصيغة: عنوانه وبنوده وجداوله غير المقفلة. $live: حذف البنود وإضافتها. --}}
@php
    $t = fn (string $key, array $with = []): string => __('contracts.ui.draft.'.$key, $with);
    $dir = $locale === 'ar' ? 'rtl' : 'ltr';
    $rows = fn (string $text): int => max(2, (int) ceil(mb_strlen($text) / 75) + substr_count($text, "\n"));
    $gap = App\Support\Contracts\Blanks::isWhole(...);
    $say = fn (string $text): string => $gap($text) ? '' : App\Support\Contracts\Blanks::say($text, $locale);
    $article = $part['kind'] === 'article' && $part['number'] !== null;
    $list = App\Support\Contracts\PartEditor::hasOpenList($part);
    $removable = $article || $part['kind'] === 'annex';
    $listTitle = '';
    foreach ($part['blocks'] as $one) {
        if ($one['type'] === 'heading') { $listTitle = $one['text']; }
        if ($one['open'] ?? false) { break; }
    }
@endphp
<input type="hidden" name="part" value="{{ $part['key'] }}">
{{-- بصمة النص كما فُتح: لا يُحفظ فوق ما عدّله غيره. --}}
<input type="hidden" name="loaded" value="{{ $loaded }}">
<label class="field">{{ $t('part_title') }}
    <input class="input" name="title" value="{{ old('title', $say($part['title'])) }}" maxlength="200" required lang="{{ $locale }}" dir="{{ $dir }}">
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
                                <textarea class="input area grow" name="cells[{{ $block['key'] }}][{{ $r }}][{{ $c }}]" rows="1" maxlength="2000" @if ($gap($cell)) placeholder="{{ $t('fill_in') }}" @endif>{{ old("cells.{$block['key']}.$r.$c", $say($cell)) }}</textarea>
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach
            </div>
        @endif
    @elseif ($live && App\Support\Contracts\Document::isDateLine($part['key'].'.'.$block['key'], $block['text']))
        {{-- تاريخ العقد يعبئه النظام، فيظهر السطر للقراءة، وما لا يُرسل يبقى كما هو. --}}
        <p class="date-line" lang="{{ $locale }}" dir="{{ $dir }}">{{ App\Support\Contracts\Blanks::html($block['text'], $locale, $part['key'].'.'.$block['key']) }}</p>
    @else
        @php($name = $block['number'] ?? $t($block['type'] === 'heading' ? 'heading' : 'paragraph'))
        <div @class(['clause' => $block['type'] === 'clause'])>
            @if ($block['type'] === 'clause')<bdi aria-hidden="true">{{ $block['number'] }}</bdi>@endif
            <div>
                <textarea class="input area grow" name="blocks[{{ $block['key'] }}]" rows="{{ $rows($block['text']) }}" maxlength="5000" @if ($gap($block['text'])) placeholder="{{ $t('fill_in') }}" @else required @endif aria-label="{{ $name }}" lang="{{ $locale }}" dir="{{ $dir }}">{{ old('blocks.'.$block['key'], $say($block['text'])) }}</textarea>
                @if ($live && $block['type'] === 'clause' && $removable)
                    <label class="check small"><input class="ok" type="checkbox" name="remove[]" value="{{ $block['key'] }}">{{ $t('remove', ['number' => $block['number']]) }}</label>
                @endif
            </div>
        </div>
    @endif
@endforeach
@if ($live && ($article || $list))
    <div id="add-clause" hidden>
        <label class="field">{{ $list ? $t('add_text_list', ['list' => $listTitle]) : $t('add_text') }}
            <textarea class="input area grow" name="add" rows="3" autocomplete="off" maxlength="5000" lang="{{ $locale }}" dir="{{ $dir }}">{{ old('add') }}</textarea>
        </label>
    </div>
    <button type="button" class="lk" data-add-clause><x-icon name="plus" /><span>{{ $t('add') }}</span></button>
@endif
@if ($live && $article)
    <label class="check small"><input class="ok" type="checkbox" name="drop" value="1" data-drop-article>{{ $t('drop') }}</label>
@endif
