{{-- ختم الجهة لمن يعمل على العقد من الشركة: عرض بلا تغيير. --}}
@php($sealed = \App\Support\Contracts\ClientSeal::preview($contract->details?->seal_path))
@if ($sealed && \App\Support\Contracts\ContractAccess::isInternal($capacities))
    <figure class="seal-seen">
        <figcaption class="muted small">{{ __('contracts.ui.seal.title') }}</figcaption>
        <div class="seal-box"><img src="{{ $sealed }}" alt="{{ __('contracts.ui.seal.title') }}"></div>
    </figure>
@endif
