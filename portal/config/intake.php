<?php

return [
    // السر المشترك مع صفحة العرض. فارغ: تُرفض كل الطلبات.
    'secret' => env('INTAKE_SECRET'),
    'tolerance_seconds' => 300,
    'max_body_bytes' => 32768,

    // قوالب المشاريع فيها أسعار وبيانات عملاء، فتبقى على الخادم خارج المستودع.
    'offers_path' => env('INTAKE_OFFERS_PATH', storage_path('app/private/offers')),

    // رابط وثيقة الاعتماد يظهر زرًا في البريد، فلا يُقبل إلا من هذا النطاق.
    'document_domain' => env('INTAKE_DOCUMENT_DOMAIN', 'wesalinnovation.sa'),
    'reply_to' => env('INTAKE_REPLY_TO', 'info@wesalinnovation.sa'),

    'mail_attempts' => 4,
];
