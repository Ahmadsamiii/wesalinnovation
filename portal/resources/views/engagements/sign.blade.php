@php($t = fn (string $key): string => __('contracts.ui.sign.'.$key))
<x-engagement :engagement="$engagement" :project="$project" :user="$user" :internal="$internal" :role="$role" :title="$title" :tag="$tag">
    @if ($track !== [])
        @include('contracts._track', ['track' => ['steps' => $track]])
    @endif
    <div class="two">
        {{-- المفتاح يبدأ بحرف، فلا يختلط برسم توقيع عقد مشروع له الرقم نفسه. --}}
        @include('contracts._sign-form', [
            'action' => route('engagements.sign.store', $engagement), 'key' => 's'.$engagement->id.'.'.$user->id.'.'.$engagement->current_version_id,
            'heading' => \App\Support\Roles\RoleTitles::fit(__('engagements.sign.title.'.$party), $project->manager), 'submit' => __('engagements.show.sign.'.$party),
            'hidden' => ['step' => $engagement->step, 'version' => $engagement->current_version_id],
        ])
        <div class="col">
            @if ($other && $party === 'person')
                <section class="panel" aria-labelledby="other-title">
                    <x-panel-head icon="check" id="other-title" :title="$t('company')" />
                    <p>{{ __('engagements.sign.other_signed') }}</p>
                    @include('contracts._strokes', ['strokes' => $other['strokes'], 'name' => $other['name']])
                    <p class="muted"><bdi>{{ $other['name'] }}</bdi>{{ __('contracts.ui.details.comma') }}{{ $other['date'] }}</p>
                </section>
            @endif
            <section class="panel" aria-labelledby="signer-title">
                <x-panel-head icon="user" id="signer-title" :title="$t('signer')" />
                @include('contracts._summary', ['rows' => [
                    [$t('name'), $signer['name']], [$t('position'), $signer['title']], ...($signer['entity'] === $signer['name'] ? [] : [[$t('entity'), $signer['entity']]]),
                ]])
            </section>
            <section class="panel" aria-labelledby="contract-title">
                <x-panel-head icon="contract" id="contract-title" :title="$t('contract')" />
                @include('contracts._summary', ['rows' => $summary])
                <a class="lk mid" href="{{ route('engagements.show', $engagement) }}"><x-icon name="doc" /><span>{{ __('engagements.show.read') }}</span></a>
            </section>
        </div>
    </div>
</x-engagement>
