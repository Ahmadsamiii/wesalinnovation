<section class="panel" aria-labelledby="services-title">
    <x-panel-head icon="list" id="services-title" :title="$t('services')" />
    <x-engagement.field field="service" :label="$f('service')" :value="$fields['service']" max="120" />
    <fieldset class="part" id="f-tasks">
        <legend>{{ $t('tasks') }}</legend>
        <p class="muted small">{{ $t($phases->isEmpty() ? 'tasks_none' : 'tasks_about') }}</p>
        @foreach ($phases as $phase)
            <details class="sheaf" data-sheaf>
                <summary>
                    <x-icon name="chevron" /><strong>{{ $phase['name'] }}</strong>
                    <span class="tag" data-chosen data-text="{{ $t('chosen') }}">{{ $t('chosen', ['on' => $phase['on'], 'total' => count($phase['tasks'])]) }}</span>
                </summary>
                <button type="button" class="lk" data-toggle data-none="{{ $t('choose_none') }}" data-every="{{ $t('choose_all') }}" hidden><x-icon name="check" /><span></span></button>
                <div class="sheaf-tasks">
                    @foreach ($phase['tasks'] as $task)
                        <label class="check"><input class="ok" type="checkbox" name="tasks[]" value="{{ $task['id'] }}" @checked($task['on'])>
                            <span><strong>{{ $task['name'] }}</strong>@if ($task['about'])<small class="muted">{{ $task['about'] }}</small>@endif</span>
                        </label>
                    @endforeach
                </div>
            </details>
        @endforeach
    </fieldset>
    @include('engagements._rows', ['table' => 'services', 'title' => $t('extra'), 'about' => $t('extra_about')])
    <div class="grid2">
        <x-engagement.field field="given" :label="$f('given')" :value="implode(PHP_EOL, $fields['given'])" lines="4" :hint="$t('line_hint')" />
        <x-engagement.field field="excluded" :label="$f('excluded')" :value="implode(PHP_EOL, $fields['excluded'])" lines="4" :hint="$t('line_hint')" />
    </div>
</section>
