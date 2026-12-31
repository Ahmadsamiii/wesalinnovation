{{-- جدول يُضاف إليه ويُحذف منه: خدمات أو مخرجات أو دفعات. وبلا برمجة يظهر بعده صفان فارغان للإضافة. --}}
<fieldset class="part" id="f-{{ $table }}" data-table="{{ $table }}">
    <legend>{{ $title }}</legend>
    <p class="muted small">{{ $about }}</p>
    @if ($table === 'payments')
        <x-engagement.field class="value" data-for="delivery" field="value" :label="$f('value')" :value="$fields['value']" max="20" money
            :hint="$t('value_hint', ['shares' => collect(config('engagements.shares'))->map(fn (int $share): string => $share.'%')->join($t('comma'), $t('and'))])" />
        <p class="alert alert-info" role="status" data-value-note hidden><x-icon name="note" /><span>{{ $t('value_custom') }}</span></p>
    @endif
    @error($table)
        <p class="alert alert-error"><x-icon name="warn" /><span>{{ $message }}</span></p>
    @enderror
    <ol class="er er-{{ $table }}" data-rows>
        @foreach ($fields[$table] as $index => $row)
            @include('engagements._row', ['number' => $index + 1])
        @endforeach
    </ol>
    <noscript>
        <ol class="er er-{{ $table }}">
            @foreach ([0, 1] as $more)
                @include('engagements._row', ['index' => count($fields[$table]) + $more, 'number' => count($fields[$table]) + $more + 1, 'row' => []])
            @endforeach
        </ol>
    </noscript>
    <template>@include('engagements._row', ['index' => '__i__', 'number' => '', 'row' => []])</template>
    <div class="er-foot">
        <button type="button" class="pill" data-add hidden><x-icon name="plus" /><span>{{ $t('add.'.$table) }}</span></button>
        @if ($table === 'payments')
            <p class="er-total" id="total"><span>{{ $t('total') }}</span> <output><bdi dir="ltr"><b role="img" aria-label="{{ __('portal.riyal') }}">{{ \App\Support\Riyal::SIGN }}</b> <span data-total>{{ $total }}</span></bdi></output></p>
        @endif
    </div>
</fieldset>
