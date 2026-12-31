<?php

/*
 * الالتزامات النظامية والإقرارات. القواعد الأولى في config/duty_rules.php، وتتحول إلى بيانات في قاعدة البيانات يعدّلها مدير النظام.
 *
 * facts: بيانات الشركة التي تُبنى عليها المواعيد، ونوع كل منها: date تاريخ، وday يوم من الشهر، وyes_no نعم أو لا.
 * لا قيمة لأي منها قبل أن يدخلها مدير النظام، ولا يُحسب موعد ما لم تكتمل بيانات قاعدته.
 */
return [
    'facts' => [
        'fiscal_year_end' => 'date',
        'registration_date' => 'date',
        'national_address_date' => 'date',
        'health_insurance_end' => 'date',
        'payroll_day' => 'day',
        'has_employees' => 'yes_no',
        'vat_registered' => 'yes_no',
        'pays_abroad' => 'yes_no',
        'has_office' => 'yes_no',
        'many_partners' => 'yes_no',
        'foreign_partner' => 'yes_no',
        'needs_auditor' => 'yes_no',
    ],

    // تُنشأ المواعيد من اليوم إلى هذا العدد من الأشهر. ما مضى لا يُنشأ بأثر رجعي، فلا يظهر تأخر لم يحدث.
    'ahead_months' => 13,

    // «قريب» في القائمة: ما بقي على موعده هذا العدد من الأيام أو أقل.
    'soon_days' => 30,

    // التذكير قبل الموعد بهذه الأيام. يصل تذكير واحد لكل مرحلة، ثم تنبيه واحد عند التأخر.
    'reminder_days' => [30, 7, 1],

    // الالتزام المستمر يُراجع كل هذا العدد من الأيام على الأقل.
    'check_days' => 365,

    // أكثر ما يُرفق من إثباتات لموعد واحد.
    'max_proofs' => 5,
];
