<?php

return [
    // ختم الشركة ملف خاص على الخادم خارج المستودع. إن غاب صدر العقد بالتوقيعين وحدهما.
    'seal' => env('CONTRACT_SEAL_PATH', storage_path('app/private/contracts/seal.png')),

    'client_reminder_days' => 2,
    'staff_reminder_days' => 1,
    // من لم يفعّل حسابه: أول تذكير بعد يوم عمل، قبل أن ينتهي رابطه، ثم كل يومي عمل. ولكل تذكير نص، فلا يزيد العدد بلا نص له.
    'activation_first_days' => 1,
    'activation_reminders' => 3,
    // بعد هذا العدد من التذكيرات يُبلَّغ مدير المشروع مرة واحدة.
    'late_after' => 3,

    // شروط لم ترد في العرض: تُعبأ في الصيغة وتظهر لمن يصوغ العقد على أنها مقترحة ليعتمدها أو يغيّرها.
    // مكان الاستضافة بلا قيمة مقترحة: التزام يحدده من يصوغ العقد لكل مشروع.
    'terms' => [
        'ar' => [
            'review' => '3 أيام عمل',
            'pay' => '5 أيام عمل',
            'support' => '12 شهرًا',
            'rounds' => 'جولتين من التعديل',
            'response' => 'يوم عمل واحد',
            'rate' => '1%',
            'cap' => '10%',
            'liab' => 'قيمة العقد',
            'cure' => '10 أيام عمل',
            'notice' => '30 يومًا',
            'conf' => 'سنتين',
            'amicable' => '15 يوم عمل',
            'city' => 'أبها',
            'attend' => '80%',
            'postpone' => '10 أيام عمل',
        ],
        'en' => [
            'review' => '3 working days',
            'pay' => '5 working days',
            'support' => '12 months',
            'rounds' => 'two revision rounds',
            'response' => '1 working day',
            'rate' => '1%',
            'cap' => '10%',
            'liab' => 'the contract value',
            'cure' => '10 working days',
            'notice' => '30 days',
            'conf' => '2 years',
            'amicable' => '15 working days',
            'city' => 'Abha',
            'attend' => '80%',
            'postpone' => '10 working days',
        ],
    ],
];
