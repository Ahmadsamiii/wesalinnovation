{{-- في رئيسية مقدم الخدمة: عقوده وحالتها، فيصل إليها قبل فتح المشروع وبعد إغلاقه. --}}
@php($mine = App\Support\Engagements\EngagementScreen::mine($user))
@if ($mine->isNotEmpty())
    <section class="page" aria-labelledby="mine-title">
        <h2 id="mine-title">{{ __('engagements.show.mine') }}</h2>
        <ul class="systems">
            @foreach ($mine as $item)
                <li>
                    <span class="system-icon"><x-icon name="contract" /></span>
                    <h3><a href="{{ $item['url'] }}">{{ $item['project'] }}</a></h3>
                    <p>{{ $item['line'] }}</p>
                    <div class="tags"><span class="tag">{{ $item['tag'] }}</span></div>
                </li>
            @endforeach
        </ul>
    </section>
@endif
