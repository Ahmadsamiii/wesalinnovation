@php($c = fn (string $cell): string => __('engagements.server.cells.'.$table.'.'.$cell))
<li data-row>
    <span class="er-number"><span class="er-name">{{ $t('row.'.$table) }}</span> <span data-number>{{ $number }}</span></span>
    @if ($table === 'services')
        <x-engagement.field :field="'services.'.$index.'.name'" :label="$c('name')" :value="$row['name'] ?? ''" lines="1" max="300" />
        <x-engagement.field :field="'services.'.$index.'.about'" :label="$c('about')" :value="$row['about'] ?? ''" lines="2" max="2000" />
    @elseif ($table === 'deliverables')
        <x-engagement.field :field="'deliverables.'.$index.'.name'" :label="$c('name')" :value="$row['name'] ?? ''" lines="2" max="500" />
        <x-engagement.field :field="'deliverables.'.$index.'.due'" :label="$c('due')" :value="$row['due'] ?? ''" lines="1" max="200" />
        <x-engagement.field :field="'deliverables.'.$index.'.criteria'" :label="$c('criteria')" :value="$row['criteria'] ?? ''" lines="3" max="1000" />
    @else
        <x-engagement.field :field="'payments.'.$index.'.name'" :label="$c('name')" :value="$row['name'] ?? ''" lines="1" max="200" />
        <x-engagement.field :field="'payments.'.$index.'.amount'" :label="$c('amount')" :value="$row['amount'] ?? ''" max="20" money />
        <x-engagement.field :field="'payments.'.$index.'.due'" :label="$c('due')" :value="$row['due'] ?? ''" lines="1" max="500" />
    @endif
    <button type="button" class="nb" data-remove hidden aria-label="{{ $t('remove') }}"><x-icon name="trash" /></button>
</li>
