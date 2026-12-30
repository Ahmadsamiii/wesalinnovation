@use('App\Enums\Honorific')
@php($gender = old('gender', $person?->gender?->value))
@php($honorific = old('honorific', $person?->honorific?->value))
<x-admin :tab="$admin ? 'users' : 'invite'" :user="$user" :heading="__('admin.tabs.invite')" :about="__('admin.invite.about', ['hours' => config('portal.invite_hours')])">
    @if ($admin)
        <a class="lk back" href="{{ route('admin.users') }}"><x-icon name="back" /><span>{{ __('admin.user.back') }}</span></a>
    @endif
    <form class="page-form" method="post" action="{{ route('admin.invite.store') }}" novalidate>
        @csrf
        <section class="panel" aria-labelledby="person-title">
            <h2 id="person-title">{{ __('admin.invite.person') }}</h2>
            <div class="pair even">
                @include('admin._field', ['name' => 'name', 'label' => __('admin.invite.name'), 'value' => $person?->name, 'required' => true])
                @include('admin._field', ['name' => 'name_en', 'label' => __('admin.invite.name_en'), 'value' => $person?->name_en, 'ltr' => true])
                @include('admin._field', ['name' => 'email', 'label' => __('admin.invite.email'), 'value' => $person?->email, 'type' => 'email', 'max' => 255, 'ltr' => true, 'required' => true, 'hint' => __('admin.invite.email_hint')])
                @include('admin._field', ['name' => 'personal_email', 'label' => __('admin.invite.personal'), 'value' => $person?->personal_email, 'type' => 'email', 'max' => 255, 'ltr' => true, 'required' => true, 'hint' => __('admin.invite.personal_hint')])
            </div>
            <fieldset class="pick">
                <legend class="pick-label">{{ __('portal.setup.gender') }}</legend>
                <div class="chips">
                    @foreach (['male', 'female'] as $value)
                        <label class="chip"><input type="radio" name="gender" value="{{ $value }}" required @checked($gender === $value)><span>{{ __('portal.setup.'.$value) }}</span></label>
                    @endforeach
                </div>
                <x-error field="gender" id="gender-error" />
            </fieldset>
            <fieldset class="pick">
                <legend class="pick-label">{{ __('admin.invite.honorific') }}</legend>
                <div class="chips">
                    @foreach (Honorific::cases() as $case)
                        <label class="chip{{ $case->isForMenOnly() ? ' men' : '' }}">
                            <input type="radio" name="honorific" value="{{ $case->value }}" @checked($honorific === $case->value)>
                            <span><b class="g-m">{{ __('portal.honorific.'.$case->value.'.m') }}</b><b class="g-f">{{ __('portal.honorific.'.$case->value.'.f') }}</b></span>
                        </label>
                    @endforeach
                </div>
                <x-error field="honorific" id="honorific-error" />
            </fieldset>
        </section>
        <section class="panel" aria-labelledby="work-title">
            <h2 id="work-title">{{ __('admin.invite.work') }}</h2>
            <div class="pair">
                @include('admin._field', ['name' => 'job_title', 'label' => __('admin.invite.title'), 'value' => $person?->job_title])
                @include('admin._field', ['name' => 'job_title_en', 'label' => __('admin.invite.title_en'), 'value' => $person?->job_title_en, 'ltr' => true])
                <label class="field">{{ __('admin.invite.department') }}
                    <select class="input" name="department_id">
                        <option value="">{{ __('admin.invite.no_department') }}</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected((string) (is_array(old('department_id')) ? '' : old('department_id', $person?->department_id)) === (string) $department->id)>{{ app()->getLocale() === 'en' ? $department->name_en : $department->name }}</option>
                        @endforeach
                    </select>
                    <x-error field="department_id" id="department-error" />
                </label>
            </div>
        </section>
        <p class="muted">{{ __('admin.invite.renew') }}</p>
        <button class="button primary"><x-icon name="send" /><span>{{ __('admin.invite.send') }}</span></button>
    </form>
</x-admin>
