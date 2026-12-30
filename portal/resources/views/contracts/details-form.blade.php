@push('head')
    <script src="{{ asset('js/contract-details.js') }}" defer></script>
    <script src="{{ asset('js/contract-seal.js') }}" defer></script>
@endpush
@php
    $t = fn (string $key): string => __('contracts.ui.details.'.$key);
    $same = (bool) old('same_person', old('_token') === null ? $details->same_person : false);
    $phone = ['type' => 'tel', 'ltr' => true, 'max' => 20, 'mode' => 'tel', 'placeholder' => '05XXXXXXXX'];
@endphp
<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    @include('contracts._track')
    @if ($returnedNote)
        <div class="alert alert-info" role="status"><x-icon name="note" /><p><strong>{{ $t('returned') }}</strong> {{ $returnedNote }}</p></div>
    @endif
    <p class="alert alert-info">{{ $t('about') }}</p>
    <form class="col" id="details-form" method="post" action="{{ route('contract.details', $project) }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="step" value="{{ $contract->step }}">
        <section class="panel" aria-labelledby="entity-title">
            <x-panel-head icon="system-management" id="entity-title" :title="$t('entity')" />
            <div class="grid2">
                @include('contracts._field', ['name' => 'entity_name', 'label' => $t('entity_name'), 'value' => $details->entity_name, 'autocomplete' => 'organization'])
                @include('contracts._field', ['name' => 'license', 'label' => $t('license'), 'value' => $details->license, 'max' => 60])
            </div>
            @include('contracts._field', ['name' => 'address', 'label' => $t('address'), 'value' => $details->address, 'hint' => $t('address_hint'), 'autocomplete' => 'street-address'])
        </section>
        <section class="panel" aria-labelledby="signatory-title">
            <x-panel-head icon="pen" id="signatory-title" :title="$t('signatory')" />
            <label class="check"><input class="ok" type="checkbox" name="same_person" value="1" data-same @checked($same)>{{ $t('same') }}</label>
            <p class="muted small" data-same-hint @if (! $same) hidden @endif>{{ $t('same_hint') }}</p>
            <div class="grid2">
                <div data-signatory @if ($same) hidden @endif>
                    @include('contracts._field', ['name' => 'signatory_name', 'label' => $t('full_name'), 'value' => $details->signatory_name, 'max' => 100, 'required' => ! $same])
                </div>
                @include('contracts._field', ['name' => 'signatory_title', 'label' => $t('position'), 'value' => $details->signatory_title, 'max' => 100, 'hint' => $t('position_hint')])
                <div data-signatory @if ($same) hidden @endif>
                    @include('contracts._field', ['name' => 'signatory_email', 'label' => $t('email'), 'value' => $details->signatory_email, 'type' => 'email', 'required' => ! $same, 'ltr' => true, 'hint' => $t('email_hint')])
                </div>
                <div data-signatory @if ($same) hidden @endif>
                    @include('contracts._field', ['name' => 'signatory_phone', 'label' => $t('phone'), 'value' => $details->signatory_phone, 'required' => ! $same] + $phone)
                </div>
            </div>
            <div class="grid2 three">
                <label class="field">{{ $t('auth_type') }}
                    <select class="input" name="auth_type" required @error('auth_type') aria-invalid="true" @enderror>
                        @foreach (['board', 'poa', 'register', 'bylaws', 'letter', 'other'] as $type)
                            <option value="{{ $type }}" @selected(old('auth_type', $details->auth_type) === $type)>{{ __('contracts.server.auth_types.'.$type) }}</option>
                        @endforeach
                    </select>
                </label>
                @include('contracts._field', ['name' => 'auth_number', 'label' => $t('auth_number'), 'value' => $details->auth_number, 'max' => 60, 'half' => true])
                @include('contracts._field', ['name' => 'auth_date', 'label' => $t('auth_date'), 'value' => $details->auth_date?->toDateString(), 'type' => 'date', 'half' => true])
            </div>
            <div class="field">
                <span id="auth-label">{{ $t('auth_file') }}</span>
                <label class="drop @error('authorization') bad @enderror" data-drop
                       data-too-big="{{ $t('too_big') }}" data-bad-type="{{ $t('bad_type') }}">
                    <x-icon name="up" />
                    <span data-drop-name>{{ $details->auth_path ? $t('replace') : $t('choose') }}</span>
                    <input type="file" name="authorization" accept=".pdf,.png,.jpg,.jpeg" aria-labelledby="auth-label" aria-describedby="auth-help"
                           @if (! $details->auth_path) required @endif>
                </label>
                <div id="auth-help">
                    <p class="alert alert-error" role="alert" data-drop-error @if (! $errors->has('authorization')) hidden @endif><x-icon name="warn" /><span>{{ $errors->first('authorization') }}</span></p>
                    @if ($details->auth_path)
                        <p class="settled"><x-icon name="check" /><span>{{ $t('attached') }} <bdi>{{ $details->auth_name }}</bdi></span></p>
                    @endif
                    <small class="muted small">{{ $t('file_hint') }}</small>
                </div>
            </div>
        </section>
        <section class="panel" aria-labelledby="rep-title">
            <x-panel-head icon="user" id="rep-title" :title="$t('rep')" />
            <div class="grid2 three">
                @include('contracts._field', ['name' => 'rep_name', 'label' => $t('full_name'), 'value' => $details->rep_name, 'max' => 100])
                @include('contracts._field', ['name' => 'rep_email', 'label' => $t('email'), 'value' => $details->rep_email, 'type' => 'email', 'ltr' => true])
                @include('contracts._field', ['name' => 'rep_phone', 'label' => $t('phone'), 'value' => $details->rep_phone] + $phone)
            </div>
        </section>
        <section class="panel" aria-labelledby="seal-title">
            <x-panel-head icon="approve" id="seal-title" :title="__('contracts.ui.seal.step')" />
            @include('contracts._seal', ['inForm' => true])
        </section>
        <section class="panel" aria-labelledby="submit-title">
            <x-panel-head icon="send" id="submit-title" :title="$t('submit_title')" />
            <p class="muted">{{ $t('submit_about') }}</p>
            <div class="act">
                <button class="button primary" name="intent" value="send"><x-icon name="send" /><span>{{ $t('send') }}</span></button>
                <button class="lk mid" name="intent" value="save" formnovalidate><x-icon name="save" /><span>{{ $t('save') }}</span></button>
            </div>
        </section>
    </form>
</x-contract>
