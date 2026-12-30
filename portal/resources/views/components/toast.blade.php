{{-- رسالة «تم» الصغيرة في أسفل يسار الشاشة، في اللغتين. رسائل الخطأ تبقى في مكانها من الصفحة. --}}
@if (session('notice'))
    <div class="toast" role="status">
        <x-icon name="check" />
        <span>{{ session('notice') }}</span>
        <button type="button" data-close aria-label="{{ __('portal.close') }}" hidden><x-icon name="close" /></button>
    </div>
@endif
