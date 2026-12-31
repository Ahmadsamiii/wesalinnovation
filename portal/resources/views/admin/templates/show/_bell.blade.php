@php($locale = $ref->variant->locale())
<div class="bellbox" data-part="bell" lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
    <div class="bell-head"><strong>{{ __('notices.title', [], $locale) }}</strong></div>
    <ul class="nts">
        @foreach ($sample['notices'] as $at => $notice)
            <li @class(['nt', 'new' => $at === 0])>
                <div class="nt-row">
                    <span class="nt-icon"><x-icon :name="['contract' => 'system-legal', 'meeting' => 'cal'][$notice['kind']] ?? 'system-projects'" /></span>
                    <span class="nt-text">
                        <strong>{{ $notice['title'] }}</strong>
                        <span class="muted"><bdi>{{ $notice['place'] ?? __('notices.kind.'.$notice['kind'], [], $locale) }}</bdi><span class="nt-time">{{ __('template_editor.preview.'.($at === 0 ? 'now' : 'yesterday'), [], $locale) }}</span></span>
                        <span class="nt-go">{{ $notice['action'] }}</span>
                    </span>
                </div>
            </li>
        @endforeach
    </ul>
</div>
