{{-- إعادة العقد بملاحظة إلى مدير المشروع، ممن يراجعه أو يوقّعه. --}}
@if ($can['return'])
    @php($say = fn (string $key): string => \App\Support\Engagements\EngagementScreen::fit($key.'.'.($internal ? 'staff' : 'person'), $engagement))
    @include('contracts._ask', [
        'action' => route('engagements.return', $engagement), 'icon' => 'note', 'seen' => ['step' => $engagement->step, 'version' => $engagement->current_version_id],
        'label' => $say('return'), 'noteLabel' => $say('return_note'), 'send' => $say('return_send'), 'about' => $say('return_about'),
    ])
@endif
