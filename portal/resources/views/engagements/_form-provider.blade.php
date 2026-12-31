<section class="panel" aria-labelledby="provider-title">
    <x-panel-head icon="user" id="provider-title" :title="$t('provider')" />
    <x-engagement.pick field="party" :label="$t('party')" :options="$t('parties')" :value="$fields['party']" />
    <div class="grid2">
        <x-engagement.field field="name" :value="$fields['name']" max="200" :hint="$t('name_hint')">
            <span data-for="person">{{ $f('name') }}</span><span data-for="company">{{ $f('entity') }}</span>
        </x-engagement.field>
        <x-engagement.field field="name_en" :label="$f('name_en')" :value="$fields['name_en']" max="200" ltr :hint="$t('name_en_hint')" />
    </div>
    <div class="grid2 thirds">
        <x-engagement.field field="id_number" :value="$fields['id_number']" max="60" ltr mode="numeric">
            <span data-for="person">{{ $f('id_number') }}</span><span data-for="company">{{ $f('registration') }}</span>
        </x-engagement.field>
        <x-engagement.field field="phone" :label="$f('phone')" :value="$fields['phone']" type="tel" max="20" ltr mode="tel" placeholder="05XXXXXXXX" />
        <x-engagement.field field="email" :label="$f('email')" :value="$fields['email']" type="email" max="255" ltr :hint="$t('email_hint')" />
    </div>
    <label class="check" id="f-id_checked">
        <input class="ok" type="checkbox" name="id_checked" value="1" @checked($fields['id_checked'])>
        <span><span data-for="person">{{ $t('id_checked.person') }}</span><span data-for="company">{{ $t('id_checked.company') }}</span></span>
    </label>
    <x-engagement.field field="address" :label="$f('address')" :value="$fields['address']" max="300" :hint="$t('address_hint')" />
    <div class="grid2" data-for="company">
        <x-engagement.field field="rep_name" :label="$f('rep_name')" :value="$fields['rep_name']" max="100" />
        <x-engagement.field field="rep_title" :label="$f('rep_title')" :value="$fields['rep_title']" max="100" :hint="__('contracts.ui.details.position_hint')" />
    </div>
    <div class="field" id="f-proof">
        <span id="proof-label">{{ $f('proof') }}</span>
        <label class="zone" data-zone data-max="20971520" data-big="{{ __('contracts.ui.details.too_big') }}" data-one="{{ __('projects.upload.one') }}" data-type="{{ __('contracts.ui.details.bad_type') }}">
            <span class="zone-icon"><x-icon name="up" /></span>
            <span class="zone-text"><strong data-zone-name>{{ $t($engagement?->proof_path ? 'proof_replace' : 'proof_choose') }}</strong><span class="muted" data-zone-hint>{{ __('projects.upload.hint') }}</span></span>
            <input type="file" name="proof" accept=".pdf,.png,.jpg,.jpeg" aria-labelledby="proof-label" aria-describedby="proof-help">
            <span class="zone-error" role="alert" data-zone-error hidden></span>
        </label>
        <div id="proof-help">
            @if ($errors->has('proof') || session('proof_again'))
                <small class="alert alert-error"><x-icon name="warn" /><span>{{ $errors->first('proof') ?: $t('proof_again') }}</span></small>
            @endif
            @if ($engagement?->proof_path)
                <p class="settled"><x-icon name="check" /><span>{{ $t('proof_kept') }} <a class="link" href="{{ route('engagements.proof', $engagement) }}" download><bdi>{{ \App\Support\Readable::text($engagement->proof_name) ?? __('engagements.show.proof_open') }}</bdi></a></span></p>
            @endif
            <small class="muted small">{{ $t('proof_hint') }}</small>
        </div>
    </div>
</section>
