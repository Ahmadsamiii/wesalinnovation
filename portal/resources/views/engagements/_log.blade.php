{{-- السجل مطوي: يُرجع إليه عند الحاجة، ولا يزاحم القرار. --}}
<details class="ask">
    <summary class="lk"><x-icon name="history" /><span>{{ __('engagements.show.log') }}</span></summary>
    <section class="panel" aria-label="{{ __('engagements.show.log') }}">
        <ul class="list">
            @foreach ($log as $item)
                <li>
                    <div>
                        <strong>{{ $item['title'] }}</strong>
                        <p class="muted small">{{ implode(__('contracts.ui.details.comma'), array_filter([$item['person'], $item['role']])) }}</p>
                        <p class="muted small">{{ $item['date'] }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
</details>
