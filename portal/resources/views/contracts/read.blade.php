{{-- معاينة العقد كما سيكون ملف PDF: الملف نفسه في إطار، وفوقه أزرار المعاينة والحفظ والطباعة. من لا يعرض متصفحه الملفات يقرأ النسخة النصية. --}}
@push('head')
    <script src="{{ asset('js/contract-pdf.js') }}" defer></script>
@endpush
<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    @php($file = route('contract.file', $project))
    <div class="row between">
        <a class="lk" href="{{ $back ?? route('contract.show', $project) }}"><x-icon name="back" /><span>{{ __('contracts.ui.back') }}</span></a>
        <div class="viewer-tools" role="toolbar" aria-label="{{ __('contracts.ui.pdf_frame') }}">
            <a class="tool" href="{{ $file }}" target="_blank" rel="noopener" title="{{ __('contracts.ui.pdf_open') }}" aria-label="{{ __('contracts.ui.pdf_open') }}"><x-icon name="expand" /></a>
            <a class="tool" href="{{ route('contract.pdf', $project) }}" title="{{ __('contracts.ui.pdf_save') }}" aria-label="{{ __('contracts.ui.pdf_save') }}"><x-icon name="down" /></a>
            <button class="tool" type="button" data-print title="{{ __('contracts.ui.pdf_print') }}" aria-label="{{ __('contracts.ui.pdf_print') }}"><x-icon name="print" /></button>
        </div>
    </div>
    <iframe class="viewer" id="contract-file" hidden title="{{ __('contracts.ui.pdf_frame') }}" data-file="{{ $file }}"></iframe>
    <div class="viewer-fallback">
        <p class="alert alert-info">{{ __('contracts.ui.pdf_fallback') }}</p>
        @include('contracts._document')
    </div>
</x-contract>
