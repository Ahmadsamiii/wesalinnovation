{{-- لوحة ختم الجهة لمالك المشروع، حتى يكتمل العقد. --}}
@if ($role === 'owner' && \App\Support\Contracts\ClientSeal::isOpen($contract))
    @push('head')
        <script src="{{ asset('js/contract-seal.js') }}" defer></script>
    @endpush
    <section class="panel" aria-labelledby="seal-title">
        <h2 id="seal-title">{{ __('contracts.ui.seal.title') }}</h2>
        <form method="post" action="{{ route('contract.seal', $project) }}" enctype="multipart/form-data">
            @csrf
            @include('contracts._seal', ['inForm' => false])
        </form>
    </section>
@endif
