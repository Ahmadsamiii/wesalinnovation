@if ($can['cancel'])
    @include('contracts._ask', [
        'action' => route('engagements.cancel', $engagement), 'icon' => 'stop', 'field' => 'reason', 'seen' => ['step' => $engagement->step, 'version' => $engagement->current_version_id],
        'label' => __('engagements.show.cancel'), 'noteLabel' => __('engagements.show.cancel_reason'), 'send' => __('engagements.show.cancel_send'), 'about' => __('engagements.show.cancel_about'),
    ])
@endif
