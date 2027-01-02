<?php

/*
 * فهرس «قوالب الرسائل»: كل رسالة ترسلها البوابة الآن، ومواضع نصوصها في ملفات اللغة.
 * اسم القالب ووقت إرساله في lang/{ar,en}/message_templates.php.
 *
 * system: مجموعته في الشاشة. to: دور المستلم. locked: لازمة للدخول أو للأمان فلا تتوقف ولا نسخة منها.
 * notice: يظهر في مركز الإشعارات. notice_action: زر الإشعار إن اختلف عن زر البريد. facts: بيانات الصندوق ومفتاح اسم كل منها، وnull لقائمة تختلف بحسب الرسالة.
 * vars: ما يجوز ذكره في النص غير بيانات الصندوق. must: ما لا يُنشر النص بدونه.
 */

$facts = fn (string $file, array $names): array => array_map(fn (string $name): string => $file.'.'.$name, $names);

$brief = ['entity' => 'client', 'project' => 'project', 'summary' => 'summary', 'days' => 'days', 'value' => 'value'];
$needed = ['entity_data' => 'contract_mail.data_facts.0.0', 'signatory_data' => 'contract_mail.data_facts.1.0', 'attachment_data' => 'contract_mail.data_facts.2.0'];

$contract = fn (string $key, string $to, array $named = [], array $more = []): array => array_replace([
    'system' => 'legal', 'to' => $to, 'place' => ['project'], 'must' => ['project'],
    'subject' => 'contract_mail.lines.'.$key.'.0', 'lines' => ['contract_mail.lines.'.$key.'.1'], 'action' => 'contract_mail.action.'.$key,
    'facts' => $facts('contract_mail.fact', $named), 'vars' => ['project', 'entity', 'value', 'days', 'manager', 'manager_phone'],
], $more);

// عقود مقدمي الخدمات: رسائلها لمدير المشروع والشؤون القانونية والمدير التنفيذي ولمقدم الخدمة، ولا مبلغ في أيٍّ منها.
$named = fn (array $names): array => array_combine($names, array_map(fn (string $name): string => 'engagements.server.facts.'.$name, $names));
$period = ['starts_on', 'days', 'support_months', 'launched_on', 'expected_end', 'ends_on'];

$engagement = fn (string $key, string $to, array $names = [], array $more = []): array => array_replace([
    'system' => 'legal', 'to' => $to, 'place' => $to === 'provider' ? ['project'] : ['provider', 'project'], 'must' => ['project'],
    'subject' => 'engagement_mail.lines.'.$key.'.0', 'lines' => ['engagement_mail.lines.'.$key.'.1'], 'action' => 'engagement_mail.action.'.str_replace('_delivery', '', $key),
    'facts' => $named($names), 'vars' => ['project', 'provider', 'manager', 'manager_phone'],
], $more);

$closing = fn (array $vars): array => ['vars' => ['project', 'provider', 'manager', 'manager_phone', ...$vars], 'must' => ['project', ...$vars]];

$second = fn (string $key): array => ['lines' => ['contract_mail.lines.'.$key.'.1', 'contract_mail.lines.'.$key.'.2']];
$ceo = ['vars' => ['project', 'entity', 'as', 'value', 'days', 'manager', 'manager_phone']];
$locked = ['locked' => true, 'notice' => false];
$activation = $locked + [
    'action' => 'contract_mail.action.activate', 'hint' => 'projects.mail.link_life', 'vars' => ['project', 'entity', 'value', 'days', 'manager', 'manager_phone', 'hours'],
];

$grouped = fn (string $key, string $to): array => [
    'system' => 'legal', 'to' => $to, 'place' => [], 'must' => [], 'facts' => null, 'vars' => ['count'], 'notice_action' => 'notices.contracts',
    'subject' => 'contract_mail.grouped.'.$key, 'lines' => ['contract_mail.grouped.about.'.$key], 'action' => 'contract_mail.grouped.action',
];

$project = fn (string $key, string $to, bool $item = true): array => [
    'system' => 'projects', 'to' => $to, 'place' => ['project'], 'must' => [$item ? 'item' : 'project'],
    'subject' => 'projects.notify.'.$key, 'lines' => ['projects.notify_body.'.$key], 'facts' => [], 'vars' => [...($item ? ['item'] : []), 'project', 'manager'],
    'action' => in_array($key, ['gate_opened', 'gate_reminder', 'gate_last'], true) ? 'projects.window.open_page' : 'projects.notify.open',
];

$approval = fn (string $title, string $line): array => [
    'system' => 'projects', 'to' => 'manager', 'place' => ['project'], 'must' => ['project'], 'vars' => ['project'],
    'subject' => 'projects.notice.'.$title, 'lines' => ['projects.notice.'.$line], 'action' => 'projects.notice.action',
    'facts' => ['approver' => 'projects.notice.approver', 'email' => 'projects.notice.email', 'phone' => 'projects.notice.phone', 'ref' => 'projects.mail.ref'],
];

$owner = fn (string $action, array $more = []): array => $more + [
    'system' => 'projects', 'to' => 'owner', 'place' => ['project'], 'must' => ['project'], 'vars' => ['project'],
    'subject' => 'projects.mail.subject', 'lines' => ['projects.mail.approved'], 'action' => 'projects.mail.'.$action, 'notice_action' => 'projects.notify.open',
    'after' => ['projects.mail.abilities', 'contract_mail.steps.0', 'contract_mail.steps.1', 'contract_mail.steps.2', 'contract_mail.steps.3'],
    'facts' => $facts('projects.mail', [
        'ref' => 'ref', 'approved_on' => 'date', 'total' => 'total', 'duration' => 'duration', 'manager' => 'manager',
        'manager_phone' => 'manager_phone', 'system' => 'system', 'username' => 'username', 'role' => 'role',
    ]),
];

$meeting = fn (string $event, bool $manager): array => [
    'system' => 'projects', 'to' => $manager ? 'manager' : 'guest', 'notice' => $manager, 'place' => ['day', 'time'],
    'must' => $manager ? ['organisation'] : [], 'vars' => [], 'subject' => 'meetings.mail.title.'.$event,
    'lines' => ['meetings.mail.'.($manager ? 'manager' : 'organisation').'.'.$event],
    'after' => $event === 'cancelled' ? ['meetings.mail.removed'] : ['meetings.mail.'.($manager ? 'manager' : 'organisation').'.place', ...(in_array($event, ['morning', 'hour'], true) ? [] : ['meetings.mail.attached'])],
    'action' => $manager ? ($event === 'cancelled' ? 'meetings.portal' : 'meetings.open') : 'meetings.mail.action.'.$event,
    'facts' => $facts('meetings.fact', ['day' => 'day', 'time' => 'time', 'length' => 'length', 'organisation' => 'organisation', 'project' => 'project']
        + ($manager ? ['contact' => 'name', 'email' => 'email', 'phone' => 'phone'] : ['manager' => 'manager'])),
];

// تذاكر الدعم الفني: لصاحب التذكرة ولمن يتولاها. لا نص رد فيها، ورقم التذكرة ورابط فتحها.
$support = fn (string $event, bool $staff): array => ['locked' => true] + [
    'system' => 'support', 'to' => $staff ? 'support_staff' : 'ticket_owner', 'place' => ['title'], 'must' => ['ticket'], 'vars' => ['ticket', 'person'],
    'subject' => 'support.notice.'.$event, 'lines' => ['support.mail.'.$event.'.'.($staff ? 'staff' : 'owner')], 'action' => 'support.notice.action',
    'facts' => ['number' => 'support.reference', 'title' => 'support.mail.subject', 'state' => 'support.mail.status'],
];

// الصورة الشخصية: تصل المراجع حين تُرفع، وتصل صاحبها باعتمادها أو برفضها مع السبب. لا صورة في الرسالة.
$photo = fn (string $event, bool $staff): array => ['locked' => true] + [
    'system' => 'account', 'to' => $staff ? 'photo_reviewer' : 'holder', 'place' => $staff ? ['person'] : [], 'must' => $staff ? ['person'] : [], 'vars' => ['person', 'reason'],
    'subject' => 'photos.notice.'.$event, 'lines' => ['photos.mail.'.$event.'.'.($staff ? 'staff' : 'owner')], 'action' => 'photos.notice.action.'.($staff ? 'staff' : 'owner'),
    'facts' => $staff ? ['person' => 'photos.mail.person'] : ($event === 'rejected' ? ['reason' => 'photos.mail.reason'] : []),
];

// الالتزامات النظامية: تذكير مسؤول الالتزام قبل موعده وعند تأخره، وخبر التأخر للمدير التنفيذي. لا بيانات مالية ولا شخصية في أي منها.
$duty = fn (string $key, string $to): array => [
    'system' => 'finance', 'to' => $to, 'place' => ['authority'], 'must' => ['duty'], 'subject' => 'duty_mail.lines.'.$key.'.0', 'lines' => ['duty_mail.lines.'.$key.'.1'],
    'action' => 'duty_mail.action', 'note' => 'duty_mail.review', 'vars' => ['duty', 'left', 'due', 'authority', 'duty_owner'],
    'facts' => ['authority' => 'duty_mail.fact.authority', 'due' => 'duty_mail.fact.due', 'duty_owner' => 'duty_mail.fact.owner'],
];

$account = fn (string $subject, array $lines, array $more): array => $more + $locked + [
    'system' => 'account', 'to' => 'holder', 'place' => [], 'subject' => $subject, 'lines' => $lines, 'facts' => [], 'note' => 'portal.mail.ignore',
];

$invite = fn (string $about, array $vars = []): array => $account('portal.mail.invite_subject', ['portal.mail.'.$about], [
    'after' => ['portal.mail.invite_line'], 'action' => 'portal.mail.invite_action', 'facts' => ['username' => 'portal.mail.username'],
    'vars' => [...$vars, 'hours'], 'must' => ['hours'],
]);

return [
    'templates' => [
        'account.code' => $account('portal.mail.code_subject', ['portal.mail.code_line'], ['vars' => ['minutes'], 'must' => ['minutes']]),
        'account.reset' => $account('portal.mail.reset_subject', ['portal.mail.reset_line'], ['action' => 'portal.mail.reset_action', 'vars' => ['minutes'], 'must' => ['minutes']]),
        'account.invite_staff' => $invite('staff_invited'),
        'account.invite_ceo' => $invite('ceo_invited', ['as']),
        'account.invite_client' => $invite('client_invited'),
        'account.invite_provider' => ['to' => 'provider'] + $invite('provider_invited'),

        'contract.data' => $contract('data', 'owner', [], ['facts' => $needed]),
        'contract.returned' => $contract('returned', 'owner', ['note' => 'note']),
        'contract.change_requested' => $contract('change_requested', 'manager', ['note' => 'note']),
        'contract.request' => $contract('request', 'manager', ['entity' => 'entity', 'signatory' => 'signatory']),
        'contract.drafting' => $contract('drafting', 'lawyer', $brief + ['requested_on' => 'requested_on', 'pm_note' => 'pm_note']),
        'contract.notes' => $contract('notes', 'lawyer', ['notes' => 'notes']),
        'contract.pm_review' => $contract('pm_review', 'manager', $brief + ['version' => 'version']),
        'contract.ceo_approval' => $contract('ceo_approval', 'ceo', $brief + ['version' => 'version'], $ceo),
        'contract.draft' => $contract('draft', 'owner', [], $second('draft')),
        'contract.approved' => $contract('approved', 'owner', ['approved_version' => 'approved_version', 'approved_by' => 'approved_by', 'approved_at' => 'time']),
        'contract.sign_code' => $locked + [
            'system' => 'legal', 'to' => 'signer', 'place' => [], 'facts' => [], 'vars' => ['project', 'minutes'], 'must' => ['project', 'minutes'],
            'subject' => 'contract_mail.code.subject', 'lines' => ['contract_mail.code.line'], 'note' => 'contract_mail.code.ignore',
        ],
        'contract.sign' => $contract('sign', 'signatory', ['username' => 'username']),
        'contract.ceo_sign' => $contract('ceo_sign', 'ceo', $brief + ['signed_for_client' => 'signed_for_client'], $ceo),
        'contract.vacant' => $contract('vacant', 'admin'),
        'contract.nobody' => $contract('nobody', 'manager', ['step' => 'step']),
        'contract.signed' => $contract('signed', 'parties', ['number' => 'number', 'effective' => 'effective']),
        'contract.kickoff' => $contract('kickoff', 'signatory'),
        'contract.kickoff_sent_pm' => $contract('kickoff_sent_pm', 'manager'),
        'contract.kickoff_sent_ceo' => $contract('kickoff_sent_ceo', 'ceo'),
        'contract.r_details' => $contract('r_details', 'owner'),
        'contract.r_activate_1' => $contract('r_activate_1', 'owner', ['username' => 'username', 'manager' => 'manager'], $activation),
        'contract.r_activate_2' => $contract('r_activate_2', 'owner', [], ['facts' => $needed] + $activation),
        'contract.r_activate_3' => $contract('r_activate_3', 'owner', ['manager' => 'manager', 'manager_phone' => 'manager_phone', 'username' => 'username'], $second('r_activate_3') + $activation),
        'contract.r_request' => $contract('r_request', 'manager'),
        'contract.r_drafting' => $contract('r_drafting', 'lawyer', ['requested_on' => 'requested_on']),
        'contract.r_pm_review' => $contract('r_pm_review', 'manager'),
        'contract.r_ceo_approval' => $contract('r_ceo_approval', 'ceo', $brief + ['version' => 'version'], $ceo),
        'contract.r_client_review' => $contract('r_client_review', 'owner', ['sent_on' => 'sent_on']),
        'contract.r_client_sign' => $contract('r_client_sign', 'signatory'),
        'contract.r_ceo_sign' => $contract('r_ceo_sign', 'ceo', $brief + ['client_signed_on' => 'client_signed_on'], $ceo),
        'contract.late' => $contract('late', 'manager', ['step' => 'step', 'waiting_on' => 'waiting_on']),
        'contracts.many' => $grouped('many', 'step'),
        'contracts.late' => $grouped('late', 'manager'),
        'contracts.mixed' => $grouped('mixed', 'manager'),
        'contracts.assigned' => $grouped('assigned', 'successor'),

        'engagement.legal' => $engagement('legal', 'lawyer', ['provider', 'service', ...$period]),
        'engagement.r_legal' => $engagement('r_legal', 'lawyer', ['provider', 'service', ...$period]),
        'engagement.ceo' => $engagement('ceo', 'ceo', ['provider', 'service', ...$period]),
        'engagement.r_ceo' => $engagement('r_ceo', 'ceo', ['provider', 'service', ...$period]),
        'engagement.vacant' => $engagement('vacant', 'admin'),
        'engagement.returned' => $engagement('returned', 'manager', ['provider', 'note']),
        'engagement.r_draft' => $engagement('r_draft', 'manager', ['provider', 'returned_on']),
        'engagement.sign' => $engagement('sign', 'provider', ['service', ...$period, 'username']),
        'engagement.r_sign' => $engagement('r_sign', 'provider', ['service', ...$period, 'username']),
        'engagement.sign_code' => $locked + [
            'system' => 'legal', 'to' => 'engagement_signer', 'place' => [], 'facts' => [], 'vars' => ['project', 'minutes'], 'must' => ['project', 'minutes'],
            'subject' => 'engagement_mail.code.subject', 'lines' => ['engagement_mail.code.line'], 'note' => 'engagement_mail.code.ignore',
        ],
        'engagement.signed' => $engagement('signed', 'manager', ['number', 'provider', 'starts_on', 'ends_on']),
        'engagement.signed_delivery' => $engagement('signed_delivery', 'manager', ['number', 'provider', 'starts_on', 'ends_on']),
        // نسخة العقد الموقّعة ملف لصاحبها وحده: لا تُنسخ لأحد، فلا تتوقف.
        'engagement.copy' => $engagement('copy', 'provider', ['number', 'effective', 'starts_on', 'ends_on'], ['locked' => true]),
        'engagement.cancelled' => $engagement('cancelled', 'provider', ['manager', 'manager_phone']),
        'engagement.ending' => $engagement('ending', 'manager', ['number', 'provider'], $closing(['ends_on'])),
        'engagement.ending_delivery' => $engagement('ending_delivery', 'manager', ['number', 'provider'], $closing(['ends_on'])),
        'engagement.ending_person' => $engagement('ending_person', 'provider', ['number'], $closing(['ends_on', 'read_days'])),
        'engagement.extended' => $engagement('extended', 'provider', ['number', 'ends_on'], $closing(['ends_on'])),
        'engagement.ended' => $engagement('ended', 'provider', ['number', 'manager', 'manager_phone'], $closing(['read_days'])),
        'engagement.late' => $engagement('late', 'manager', ['provider', 'step', 'waiting_on']),

        'owner.activation' => $owner('activate', ['hint' => 'projects.mail.link_life', 'vars' => ['project', 'hours']] + $locked),
        'owner.approved' => $owner('enter'),
        'approval.approved' => $approval('approved', 'check'),
        'approval.second' => $approval('second', 'why.second'),
        'approval.mail_failed' => $approval('mail_failed', 'check'),
        'approval.company_email' => $approval('approved', 'why.company_email'),
        'approval.suspended_account' => $approval('approved', 'why.suspended_account'),
        'approval.provider_account' => $approval('approved', 'why.provider_account'),
        'project.added' => $project('added', 'members', false),
        'project.phase_started' => $project('phase_started', 'owner'),
        'project.deliverable' => $project('deliverable', 'owner'),
        'project.gate_opened' => $project('gate_opened', 'owner'),
        'project.gate_reminder' => $project('gate_reminder', 'owner'),
        'project.gate_last' => $project('gate_last', 'owner'),
        'project.gate_approved' => $project('gate_approved', 'manager'),
        'project.gate_changes' => $project('gate_changes', 'manager'),
        'project.gate_implicit' => $project('gate_implicit', 'both'),
        'project.comment' => $project('comment', 'both'),
        'project.need_done' => $project('need_done', 'manager'),
        'project.invoice' => $project('invoice', 'owner', false),
        'duty.before' => $duty('before', 'duty_owner'),
        'duty.last' => $duty('last', 'duty_owner'),
        'duty.late' => $duty('late', 'duty_owner'),
        'duty.late_ceo' => $duty('late_ceo', 'ceo'),
        'support.owner_opened' => $support('opened', false),
        'support.owner_reply' => $support('reply', false),
        'support.owner_closed' => $support('closed', false),
        'support.owner_reopened' => $support('reopened', false),
        'support.staff_opened' => $support('opened', true),
        'support.staff_reply' => $support('reply', true),
        'support.staff_closed' => $support('closed', true),
        'support.staff_reopened' => $support('reopened', true),
        'photo.staff_submitted' => $photo('submitted', true),
        'photo.owner_approved' => $photo('approved', false),
        'photo.owner_rejected' => $photo('rejected', false),
        'meeting.guest_booked' => $meeting('booked', false),
        'meeting.guest_moved' => $meeting('moved', false),
        'meeting.guest_cancelled' => $meeting('cancelled', false),
        'meeting.guest_morning' => $meeting('morning', false),
        'meeting.guest_hour' => $meeting('hour', false),
        'meeting.manager_booked' => $meeting('booked', true),
        'meeting.manager_moved' => $meeting('moved', true),
        'meeting.manager_cancelled' => $meeting('cancelled', true),
        'meeting.manager_morning' => $meeting('morning', true),
        'meeting.manager_hour' => $meeting('hour', true),
    ],

    // ما يصلح رسالة قصيرة في الرسائل النصية وWhatsApp: للعميل، أو رمز، أو رابط حساب.
    'short' => [
        'account.code', 'account.reset', 'account.invite_staff', 'account.invite_ceo', 'account.invite_client', 'account.invite_provider',
        'contract.sign_code', 'contract.sign', 'contract.r_client_sign', 'engagement.sign_code', 'engagement.sign',
        'meeting.guest_booked', 'meeting.guest_moved', 'meeting.guest_cancelled', 'project.deliverable', 'project.gate_last', 'project.invoice',
    ],

    // أي مرشح في شاشة القوالب يظهر فيه دور المستلم.
    'audiences' => [
        'holder' => ['clients', 'staff', 'managers', 'specialists'], 'owner' => ['clients'], 'signatory' => ['clients'], 'guest' => ['clients'],
        'signer' => ['clients', 'managers'], 'parties' => ['clients', 'managers', 'specialists'], 'members' => ['clients', 'staff'], 'both' => ['clients', 'managers'],
        'manager' => ['managers'], 'ceo' => ['managers'], 'admin' => ['managers'], 'lawyer' => ['specialists'],
        'provider' => ['providers'], 'engagement_signer' => ['providers', 'managers'],
        'ticket_owner' => ['clients', 'staff', 'providers'], 'photo_reviewer' => ['staff'], 'support_staff' => ['staff'],
        'duty_owner' => ['managers', 'specialists'], 'step' => ['clients', 'managers', 'specialists'], 'successor' => ['managers', 'specialists'],
    ],

    // القالب العام: حقول كل نسخة ومواضعها في ملفات اللغة.
    'general' => [
        'salam' => ['portal.mail.salam'],
        'morning' => ['portal.mail.morning'], 'afternoon' => ['portal.mail.afternoon'], 'evening' => ['portal.mail.evening'], 'formal' => ['portal.mail.formal'],
        'press' => ['portal.mail.press.m', 'portal.mail.press.f'], 'press_x' => ['portal.mail.press.x'], 'link_hint' => ['portal.mail.link_hint'],
        'signoff' => ['portal.mail.signoff.m', 'portal.mail.signoff.f', 'portal.mail.signoff.x'],
        'signer' => ['portal.mail.signer'], 'rights' => ['portal.mail.rights'],
    ],
];
