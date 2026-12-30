<?php

return [
    'company_domain' => env('PORTAL_COMPANY_DOMAIN', 'wesalinnovation.sa'),

    // إقفال الحساب بعد محاولات خاطئة، ثم يُفتح وحده (الدستور: المادة 155).
    'lock_attempts' => 5,
    'lock_minutes' => 15,

    // روابط أيقونات تذييل البريد، بترتيب ظهورها من اليسار.
    'links' => [
        'web' => 'https://wesalinnovation.sa',
        'phone' => 'tel:+966500039204',
        'whatsapp' => 'https://wa.me/966500039204',
        'mail' => 'mailto:info@wesalinnovation.sa',
        'x' => 'https://x.com/wesalInnovation',
        'instagram' => 'https://www.instagram.com/wesalInnovation',
        'linkedin' => 'https://www.linkedin.com/company/wesalksa0',
    ],

    // من تصله نسخة (CC) من رسائل البوابة. فارغ: لا نسخة.
    'copy_to' => env('MAIL_COPY_TO'),

    'invite_hours' => 72,
    'reset_minutes' => 30,

    'code_minutes' => 10,
    'code_resend_seconds' => 60,
    'pending_login_minutes' => 10,
    'backup_codes' => 10,
    'password_min' => 12,

    // تنتهي الجلسة بعد 15 دقيقة خمول أو 12 ساعة من الدخول (الدستور: المادة 113).
    // المادة 76 من الدستور: 90 يومًا ما لم يحدد المستخدم غيرها.
    'audit_days' => 90,
    'notice_days' => 90,

    'idle_minutes' => (int) env('SESSION_IDLE_TIMEOUT', 15),
    'absolute_minutes' => (int) env('SESSION_ABSOLUTE_TIMEOUT', 720),
];
