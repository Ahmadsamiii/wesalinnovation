<?php

/*
 * القواعد الأولى للالتزامات، تُزرع في قاعدة البيانات مرة واحدة ولا تُستبدل بعدها (App\Support\Duties\DutySeed).
 * كل ما فيها اقتراح لم يراجعه مختص: الجهة، والموعد، والتكرار، ومن يتولى الالتزام. لا يُعتمد شيء منها
 * ولا يُرسل بها تذكير حتى يراجعها المختص ويؤكد مدير النظام مراجعتها من شاشة الإعدادات.
 *
 * الصف: [الرمز، النوع، المسؤول، التكرار، [الاسم عربي، الاسم إنجليزي], الجهة، قاعدة الموعد، شرطه، خطواته].
 * قاعدة الموعد: month_day [يوم الشهر أو null، بيان اليوم، فرق الأشهر، فرق الأيام]،
 * أو year_anchor [بيان التاريخ، فرق الأشهر، فرق الأيام]، أو event_days [أيام]. وnull: لا قاعدة موعد بعد.
 * شرطه: بيان نعم أو لا يلزم أن يكون «نعم»، وإلا لا يسري الالتزام.
 */

$month = fn (?int $day, ?string $anchor = null, int $months = 0, int $days = 0): array => ['month_day', $anchor, $day, $months, $days];
$year = fn (string $anchor, int $months = 0, int $days = 0): array => ['year_anchor', $anchor, null, $months, $days];
$event = fn (int $days): array => ['event_days', null, null, 0, $days];

return [
    'authorities' => [
        'zatca' => ['هيئة الزكاة والضريبة والجمارك', 'Zakat, Tax and Customs Authority'],
        'commerce' => ['وزارة التجارة', 'Ministry of Commerce'],
        'gosi' => ['المؤسسة العامة للتأمينات الاجتماعية', 'General Organization for Social Insurance'],
        'hr' => ['وزارة الموارد البشرية والتنمية الاجتماعية', 'Ministry of Human Resources and Social Development'],
        'sdaia' => ['الهيئة السعودية للبيانات والذكاء الاصطناعي', 'Saudi Data and AI Authority'],
        'health' => ['مجلس الضمان الصحي', 'Council of Health Insurance'],
        'post' => ['البريد السعودي (سبل)', 'Saudi Post (SPL)'],
        'ip' => ['الهيئة السعودية للملكية الفكرية', 'Saudi Authority for Intellectual Property'],
        'municipal' => ['البلدية', 'Municipality'],
    ],

    'steps' => [
        'file' => [
            ['تجهيز البيانات والمستندات', 'Prepare the data and documents'],
            ['التقديم في بوابة الجهة', 'File on the authority portal'],
            ['سداد المستحق إن وجد', 'Pay any amount due'],
            ['حفظ الإثبات في وصال', 'Save the proof in Wesal'],
        ],
        'confirm' => [
            ['مراجعة البيانات المسجلة', 'Review the recorded details'],
            ['التأكيد أو التحديث في بوابة الجهة', 'Confirm or update on the authority portal'],
            ['حفظ الإثبات في وصال', 'Save the proof in Wesal'],
        ],
        'event' => [
            ['تجهيز ما يلزم', 'Prepare what is needed'],
            ['تنفيذ الإجراء أو إبلاغ الجهة', 'Carry out the action or inform the authority'],
            ['حفظ الإثبات في وصال', 'Save the proof in Wesal'],
        ],
        'policy' => [
            ['مراجعة الوثيقة أو الإجراء', 'Review the document or procedure'],
            ['تحديث ما يحتاج تحديثًا', 'Update what needs updating'],
            ['تسجيل المراجعة', 'Record the review'],
        ],
    ],

    'rules' => [
        // بمواعيد: شهرية.
        ['withholding', 'finance', 'accountant', 'monthly', ['نموذج ضريبة الاستقطاع', 'Withholding tax form'], 'zatca', $month(10), 'pays_abroad', 'file'],
        ['insurance', 'people', 'hr', 'monthly', ['اشتراكات التأمينات الاجتماعية', 'Social insurance contributions'], 'gosi', $month(15), 'has_employees', 'file'],
        ['wages', 'people', 'hr', 'monthly', ['ملف حماية الأجور', 'Wage protection file'], 'hr', $month(null, 'payroll_day', -1), 'has_employees', 'file'],
        ['vat', 'finance', 'accountant', 'monthly', ['إقرار ضريبة القيمة المضافة', 'VAT return'], 'zatca', null, 'vat_registered', 'file'],

        // بمواعيد: سنوية.
        ['national_address', 'registry', 'legal', 'yearly', ['تجديد العنوان الوطني للشركة', 'Renew the company national address'], 'post', $year('national_address_date'), null, 'confirm'],
        ['registration', 'registry', 'legal', 'yearly', ['التأكيد السنوي للسجل التجاري', 'Yearly confirmation of the commercial registration'], 'commerce', $year('registration_date'), null, 'confirm'],
        ['beneficial_owner', 'registry', 'legal', 'yearly', ['تأكيد بيانات المستفيد الحقيقي', 'Beneficial owner confirmation'], 'commerce', $year('registration_date'), null, 'confirm'],
        ['zakat', 'finance', 'accountant', 'yearly', ['الإقرار الزكوي', 'Zakat return'], 'zatca', $year('fiscal_year_end', 4), null, 'file'],
        ['income_tax', 'finance', 'accountant', 'yearly', ['إقرار ضريبة الدخل', 'Income tax return'], 'zatca', null, 'foreign_partner', 'file'],
        ['statements', 'finance', 'accountant', 'yearly', ['إيداع القوائم المالية', 'Deposit the financial statements'], 'commerce', $year('fiscal_year_end', 6), null, 'file'],
        ['assembly', 'registry', 'ceo', 'yearly', ['الجمعية العامة السنوية للشركاء', 'Yearly general assembly of the partners'], 'commerce', $year('fiscal_year_end', 6), 'many_partners', 'event'],
        ['partners_report', 'registry', 'ceo', 'yearly', ['إرسال القوائم وتقرير المدير إلى الشركاء', 'Send the statements and the manager report to the partners'], 'commerce', null, 'many_partners', 'event'],
        ['staff_statement', 'people', 'hr', 'yearly', ['البيان السنوي بالعاملين', 'Yearly statement of employees'], 'hr', null, 'has_employees', 'file'],
        ['health_insurance', 'people', 'hr', 'yearly', ['تجديد التأمين الصحي للموظفين', 'Renew employee health insurance'], 'health', $year('health_insurance_end'), 'has_employees', 'file'],
        ['municipal_licence', 'registry', 'legal', 'yearly', ['تجديد الرخصة البلدية', 'Renew the municipal licence'], 'municipal', null, 'has_office', 'file'],

        // عند حدوث أمر.
        ['registry_change', 'registry', 'legal', 'event', ['تحديث بيانات السجل التجاري', 'Update the commercial registration'], 'commerce', $event(15), null, 'event'],
        ['new_activity', 'registry', 'legal', 'event', ['إثبات ممارسة نشاط جديد أو إصدار ترخيصه', 'Prove a new activity or get its licence'], 'commerce', $event(90), null, 'event'],
        ['partners_minutes', 'registry', 'legal', 'event', ['محضر قرارات الشركاء', 'Minutes of the partners decisions'], 'commerce', null, null, 'event'],
        ['contract_document', 'people', 'hr', 'event', ['توثيق عقد الموظف', 'Document the employment contract'], 'hr', null, 'has_employees', 'event'],
        ['insurance_join', 'people', 'hr', 'event', ['تسجيل الموظف الجديد في التأمينات', 'Register a new employee for social insurance'], 'gosi', null, 'has_employees', 'event'],
        ['insurance_leave', 'people', 'hr', 'event', ['استبعاد الموظف من التأمينات', 'Remove a leaver from social insurance'], 'gosi', null, 'has_employees', 'event'],
        ['final_dues', 'people', 'hr', 'event', ['تصفية حقوق الموظف عند انتهاء عقده', 'Settle an employee dues when the contract ends'], 'hr', $event(7), 'has_employees', 'event'],
        ['work_injury', 'people', 'hr', 'event', ['الإبلاغ عن إصابة عمل', 'Report a work injury'], 'gosi', $event(3), 'has_employees', 'event'],
        ['establishment_file', 'people', 'hr', 'event', ['تحديث بيانات المنشأة لدى الوزارة', 'Update the establishment file at the Ministry'], 'hr', $event(10), null, 'event'],
        ['data_requests', 'data', 'legal', 'event', ['الرد على طلبات أصحاب البيانات', 'Answer requests from data owners'], 'sdaia', $event(30), null, 'event'],
        ['data_breach', 'data', 'it', 'event', ['الإبلاغ عن تسرب البيانات', 'Report a data breach'], 'sdaia', $event(3), null, 'event'],

        // مستمرة.
        ['accounting_records', 'finance', 'accountant', 'ongoing', ['السجلات المحاسبية ومستنداتها', 'Accounting records and their documents'], 'commerce', null, null, 'policy'],
        ['company_details', 'registry', 'legal', 'ongoing', ['بيانات الشركة على العقود والوثائق', 'Company details on contracts and documents'], 'commerce', null, null, 'policy'],
        ['employee_files', 'people', 'hr', 'ongoing', ['سجلات الموظفين وملفاتهم', 'Employee records and files'], 'hr', null, 'has_employees', 'policy'],
        ['work_rules', 'people', 'hr', 'ongoing', ['لائحة تنظيم العمل', 'Work rules'], 'hr', null, 'has_employees', 'policy'],
        ['conduct_rules', 'people', 'hr', 'ongoing', ['ضوابط الحماية من التعديات السلوكية', 'Rules protecting against misconduct at work'], 'hr', null, 'has_employees', 'policy'],
        ['training_policy', 'people', 'hr', 'ongoing', ['سياسة تدريب الموظفين السعوديين', 'Training policy for Saudi employees'], 'hr', null, 'has_employees', 'policy'],
        ['privacy_policy', 'data', 'legal', 'ongoing', ['سياسة الخصوصية وإبلاغ أصحاب البيانات', 'Privacy policy and informing data owners'], 'sdaia', null, null, 'policy'],
        ['processing_record', 'data', 'it', 'ongoing', ['سجل أنشطة معالجة البيانات', 'Record of data processing activities'], 'sdaia', null, null, 'policy'],
        ['data_protection', 'data', 'it', 'ongoing', ['حماية البيانات وإتلافها بعد انتهاء الغرض', 'Protecting data and deleting it once no longer needed'], 'sdaia', null, null, 'policy'],
        ['processor_contracts', 'data', 'legal', 'ongoing', ['عقد مع كل جهة تعالج البيانات عن الشركة', 'Contract with everyone who processes data for the company'], 'sdaia', null, null, 'policy'],
        ['licensed_assets', 'data', 'it', 'ongoing', ['استخدام برامج وخطوط وصور مرخصة', 'Using licensed software, fonts and images'], 'ip', null, null, 'policy'],
        ['auditor', 'finance', 'accountant', 'ongoing', ['تعيين مراجع حسابات', 'Appointing an auditor'], 'commerce', null, 'needs_auditor', 'policy'],
    ],
];
