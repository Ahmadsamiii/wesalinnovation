@php
    $t = fn (string $key, array $with = []): string => __('contracts.ui.templates.'.$key, $with);
    // اسم الصيغة بلغة الواجهة، لا بلغة العقد. والمضافة بلغة واحدة يبقى اسمها كما كُتب.
    $shown = fn (array $item): array => collect($templates)->where('key', $item['key'])->firstWhere('locale', app()->getLocale()) ?? $item;
@endphp
<x-legal :user="$user" :title="__('contracts.ui.nav_templates')" :about="$t('about')" tab="templates">
    <section class="panel" aria-labelledby="list-title">
        <h2 id="list-title">{{ $t('list') }}</h2>
        <ul class="list">
            @foreach ($templates as $template)
                <li>
                    <div>
                        <strong lang="{{ $shown($template)['locale'] }}">{{ $shown($template)['name'] }}</strong>
                        <p class="muted" lang="{{ $shown($template)['locale'] }}">{{ $shown($template)['about'] }}</p>
                    </div>
                    <span class="tag">{{ __('contracts.ui.template.locales.'.$template['locale']) }}</span>
                    @if ($template['custom'] || $template['updated'])<span class="tag soft">{{ $t($template['custom'] ? 'added' : 'updated') }}</span>@endif
                    <span class="muted">{{ $t('articles', ['count' => $template['articles']]) }}</span>
                    <a class="lk" href="{{ route('contracts.templates.edit', $template['id']) }}" aria-label="{{ $t('edit') }}: {{ $shown($template)['name'] }}"><x-icon name="pen" /><span>{{ $t('edit') }}</span></a>
                </li>
            @endforeach
        </ul>
        <p class="alert alert-info">{{ $t('note') }}</p>
        <details class="ask" @if ($errors->any()) open @endif>
            <summary class="button primary auto"><x-icon name="plus" /><span>{{ $t('add') }}</span></summary>
            <form method="post" action="{{ route('contracts.templates.store') }}">
                @csrf
                <div class="grid2">
                    @include('contracts._field', ['name' => 'name', 'label' => $t('name'), 'max' => 120])
                    <label class="field">{{ $t('base') }}
                        <select class="input" name="kind" required>
                            @foreach (collect($templates)->where('custom', false)->unique('key') as $template)
                                <option value="{{ $template['key'] }}" @selected(old('kind') === $template['key'])>{{ $shown($template)['name'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">{{ $t('locale') }}
                        <select class="input" name="locale" required>
                            @foreach (['ar', 'en'] as $code)
                                <option value="{{ $code }}" @selected(old('locale', app()->getLocale()) === $code)>{{ __('contracts.ui.template.locales.'.$code) }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <button class="button secondary"><x-icon name="plus" /><span>{{ $t('create') }}</span></button>
            </form>
        </details>
    </section>
</x-legal>
