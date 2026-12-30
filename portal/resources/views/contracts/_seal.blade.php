{{-- اختيار ختم الجهة ومعاينته. $inForm: داخل نموذج بيانات الجهة، فيُحفظ معها. --}}
@php
    $t = fn (string $key): string => __('contracts.ui.seal.'.$key);
    $sealed = \App\Support\Contracts\ClientSeal::preview($contract->details?->seal_path);
@endphp
<div class="seal">
    <div class="seal-box" data-seal-box>
        @if ($sealed)
            <img src="{{ $sealed }}" alt="{{ $t('ready') }}">
        @else
            <span>{{ $t('none') }}</span>
        @endif
    </div>
    <div class="seal-side">
        <p class="muted" id="seal-about">{{ App\Support\Roles\RoleTitles::fit($t('about'), $contract->project->manager) }}</p>
        <label class="drop @error('seal') bad @enderror" data-seal="{{ $t('invalid') }}">
            <x-icon name="up" />
            <span data-seal-name>{{ $sealed ? $t('replace') : $t('choose') }}</span>
            <input type="file" name="seal" accept="image/png,.png" aria-label="{{ $t('label') }}" aria-describedby="seal-about seal-help seal-hint" @required(! $inForm)>
        </label>
        <p class="alert alert-error" id="seal-help" role="alert" data-seal-error @if (! $errors->has('seal')) hidden @endif><x-icon name="warn" /><span>{{ $errors->first('seal') }}</span></p>
        <small class="muted small" id="seal-hint">{{ $t('hint') }}</small>
        @if (! $inForm || $sealed)
            <div class="act">
                @unless ($inForm)
                    <button class="button save auto"><x-icon name="save" /><span>{{ $t('save') }}</span></button>
                @endunless
                @if ($sealed)
                    <button class="lk" @if ($inForm) name="intent" value="unseal" @else formaction="{{ route('contract.seal.remove', $project) }}" @endif formnovalidate><x-icon name="trash" /><span>{{ $t('remove') }}</span></button>
                @endif
            </div>
        @endif
    </div>
</div>
