@php($t = fn (string $key): string => __('contracts.ui.sign.'.$key))
<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    @if ($party === 'company')
        <p class="alert alert-info">{{ App\Models\Project::tidy(strtr($t('other_signed'), App\Support\Contracts\ContractFacts::signing($contract, $user))) }}</p>
    @endif
    @include('contracts._track')
    <div class="two">
        @include('contracts._sign-form', [
            'action' => route('contract.sign.store', $project), 'key' => $contract->id.'.'.$user->id.'.'.$version['id'], 'heading' => $t($party), 'submit' => $t('submit'),
            'hidden' => ['step' => $contract->step, 'version' => $version['id']] + ($party === 'company' ? ['seal' => App\Support\Contracts\ClientSeal::mark($contract)] : []),
        ])
        <div class="col">
            @if ($other)
                <section class="panel" aria-labelledby="other-title">
                    <x-panel-head icon="check" id="other-title" :title="$t($party === 'company' ? 'client' : 'company')" />
                    @include('contracts._strokes', ['strokes' => $other['strokes'], 'name' => $other['name']])
                    <p class="muted"><bdi>{{ $other['name'] }}</bdi>{{ __('contracts.ui.details.comma') }}{{ $other['date'] }}</p>
                    @include('contracts._seal-seen')
                </section>
            @endif
            @include('contracts._seal-panel')
            <section class="panel" aria-labelledby="signer-title">
                <x-panel-head icon="user" id="signer-title" :title="$t('signer')" />
                @include('contracts._summary', ['rows' => [[$t('name'), $signer['name']], [$t('position'), $signer['title']], [$t('entity'), $signer['entity']]]])
            </section>
            <section class="panel" aria-labelledby="contract-title">
                <x-panel-head icon="contract" id="contract-title" :title="$t('contract')" />
                @include('contracts._summary', ['rows' => $summary])
                <a class="lk mid" href="{{ route('contract.read', $project) }}"><x-icon name="doc" /><span>{{ __('contracts.ui.read') }}</span></a>
            </section>
        </div>
    </div>
</x-contract>
