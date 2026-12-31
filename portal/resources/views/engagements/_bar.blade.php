{{-- زر القرار على الجوال: ثابت أسفل الشاشة، فلا يُطلب في آخر النص. --}}
@php($t = fn (string $key): string => __('engagements.show.'.$key))
<div class="bar">
    <a class="lk" href="#decision-title" data-open-return><x-icon name="note" /><span>{{ $t('return.'.($internal ? 'staff' : 'person')) }}</span></a>
    @if ($can['sign'])
        <a class="button primary" href="{{ route('engagements.sign', $engagement) }}"><x-icon name="pen" /><span>{{ $t('sign.'.($internal ? 'company' : 'person')) }}</span></a>
    @else
        <button class="button primary" form="decision"><x-icon name="approve" /><span>{{ $t('approve') }}</span></button>
    @endif
</div>
