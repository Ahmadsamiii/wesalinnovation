<section class="panel" aria-labelledby="terms-title">
    <x-panel-head icon="cal" id="terms-title" :title="$t('terms')" />
    <div class="grid2">
        <x-engagement.pick field="support" :label="$t('support')" :options="$t('answers')" :value="$fields['support']" />
        <x-engagement.pick field="locale" :label="__('contracts.ui.template.locale')" :options="__('contracts.ui.template.locales')" :value="$fields['locale']" :hint="$t('locale_hint')" />
    </div>
    <p class="alert alert-info" role="status" data-renewed data-all="{{ $t('renewed') }}" data-some="{{ $t('untouched') }}" hidden><x-icon name="refresh" /><span></span></p>
    <div class="grid2 thirds">
        <x-engagement.field field="starts_on" :label="$f('starts_on')" :value="$fields['starts_on']" type="date" />
        <x-engagement.field field="days" :label="$f('days')" :value="$fields['days']" max="3" ltr mode="numeric" :hint="$t('days_hint')" />
        <x-engagement.field data-for="support" field="support_months" :label="$f('support_months')" :value="$fields['support_months']" max="2" ltr mode="numeric" :hint="$t('months_hint')" />
    </div>
    <details class="sheaf" @if ($errors->has('terms.*')) open @endif>
        <summary><x-icon name="chevron" /><strong>{{ $t('periods') }}</strong><span class="muted small">{{ $t('periods_about') }}</span></summary>
        <div class="grid2 thirds">
            @foreach (\App\Support\Engagements\EngagementInput::TERMS as $term)
                <x-engagement.field :field="'terms.'.$term" :label="__('engagements.server.terms.'.$term)" :value="$fields['terms'][$term]" max="120" />
            @endforeach
        </div>
    </details>
    <details class="sheaf" @if ($errors->hasAny(['datakinds', 'datasubjects', 'aitools'])) open @endif>
        <summary><x-icon name="chevron" /><strong>{{ $t('privacy') }}</strong><span class="muted small">{{ $t('privacy_about') }}</span></summary>
        <div class="grid2 thirds">
            @foreach (['datakinds', 'datasubjects', 'aitools'] as $field)
                <x-engagement.field :field="$field" :label="$f($field)" :value="$fields[$field]" lines="2" max="500" />
            @endforeach
        </div>
    </details>
    <x-engagement.field field="special" :label="$f('special')" :value="implode(PHP_EOL, $fields['special'])" lines="2" :hint="$t('special_hint')" />
</section>
