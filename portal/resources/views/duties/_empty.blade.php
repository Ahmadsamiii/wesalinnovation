{{-- لا بيانات للشركة بعد: لا موعد يُحسب. --}}
<section class="panel none" aria-labelledby="none-title">
    <span class="none-icon"><x-icon name="cal" /></span>
    <h2 id="none-title">{{ __('duties.none.title') }}</h2>
    <p>{{ __('duties.none.text') }}</p>
    @if (\App\Support\Access::isAdmin($user))
        <a class="button primary" href="{{ route('admin.duties') }}"><x-icon name="key" /><span>{{ __('duties.none.admin') }}</span></a>
    @else
        <p class="muted">{{ __('duties.none.wait') }}</p>
    @endif
</section>
