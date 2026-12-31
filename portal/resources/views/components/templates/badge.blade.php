{{-- حال القالب عند مدير النظام: مسودة لم تُنشر، أو نص معدّل منشور. --}}
@props(['of', 'kind' => 'message'])
<span @class(['state', 'state-wait' => $of === 'draft', 'state-now' => $of !== 'draft'])><x-icon :name="$of === 'draft' ? 'pen' : 'check'" />{{ __('templates.state.'.$kind.'.'.$of) }}</span>
