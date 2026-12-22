<?php
/* واجهة صفحة الشركة: الثوابت والنصوص والجداول والتحقق من الإدخال. لا استعلامات مواعيد ولا بريد هنا.
   تُحمَّل من api/company.php وحده، وتُرفض أي زيارة مباشرة لها. */
if (!defined('COMPANY_API')) { http_response_code(404); exit; }

/* ---------- ثوابت قابلة للضبط ----------
   كل ثابت يُقرأ أولاً من api/config.php إن عُرّف هناك، وإلا يؤخذ ما يلي.
   لا يوجد بعد تقويم مستشارين فعلي: المتاح من المواعيد يُحسب من هذه الثوابت وحدها. */
foreach ([
    'COMPANY_TZ'               => 'Asia/Riyadh',
    'COMPANY_WORK_DAYS'        => [0, 1, 2, 3, 4],   // رقم اليوم كما في date('w'): الأحد 0 إلى الخميس 4
    'COMPANY_DAY_START'        => 540,               // 9:00 بالدقائق من منتصف الليل
    'COMPANY_DAY_END'          => 1020,              // 17:00، وعلى كل موعد أن ينتهي عندها أو قبلها
    'COMPANY_BREAK_START'      => 720,               // 12:00
    'COMPANY_BREAK_END'        => 780,               // 13:00
    'COMPANY_STEP'             => 30,                // بداية موعد كل 30 دقيقة
    'COMPANY_MIN_NOTICE_HOURS' => 24,                // أقل مهلة بين لحظة الحجز وبداية الموعد
    'COMPANY_MAX_DAYS'         => 60,                // أبعد يوم يمكن حجزه من اليوم
    'COMPANY_ADVISORS'         => 1,                 // عدد المواعيد المتزامنة المسموحة
    'COMPANY_DURATIONS'        => ['s' => 20, 'm' => 45, 'l' => 120],
    'COMPANY_SUBMIT_PER_HOUR'  => 6,                 // إرسالات العنوان الواحد في الساعة
    'COMPANY_BUSY_PER_MINUTE'  => 60,                // كل طلبات العنوان الواحد في الدقيقة
    'COMPANY_PER_EMAIL_DAY'    => 5,                 // معاملات البريد الواحد في اليوم
    'COMPANY_PER_PHONE_DAY'    => 5,                 // معاملات الجوال الواحد في اليوم
    'COMPANY_MAX_OPEN_CONSULTS' => 3,                // أقصى استشارات معلّقة (booked) للبريد الواحد
    'COMPANY_BAD_TOKEN_HOUR'   => 30,                // محاولات التتبع الفاشلة من العنوان الواحد في الساعة
    'COMPANY_MAX_FILES'        => 5,
    'COMPANY_MAX_FILE_BYTES'   => 5242880,           // 5 ميجابايت للملف
    'COMPANY_MAX_JSON_BYTES'   => 65536,
    'COMPANY_PAGE_SIZE'        => 50,
    'COMPANY_IDEM_PURGE_ODDS'  => 20,                // تنظيف مفاتيح idem المنتهية بمعدل مرة كل N إدراجات (1 = دائمًا)
] as $k => $v) { if (!defined($k)) { define($k, $v); } }

const COMPANY_KIND_PREFIX = ['request' => 'R', 'consult' => 'K', 'contact' => 'C'];
/* مراحل كل نوع بترتيبها. الحالة الحالية أحد مفاتيحها، وآخر مرحلة تعني اكتمال المسار */
const COMPANY_STAGES = [
    'request' => ['received', 'review', 'contacted', 'progress', 'done'],
    'consult' => ['booked', 'confirmed', 'held', 'summary'],
    'contact' => ['received', 'review', 'routed', 'replied', 'closed'],
];
/* حالة إضافية للاستشارة وحدها يضعها الفريق: تحرّر الموعد ولا تظهر ضمن مراحل المسار */
const COMPANY_CANCELLED = 'cancelled';
/* أدوار الفريق المخوّلة بطلبات الشركة (بيانات العملاء الكاملة ومرفقاتهم): أقل ما يلزم، دون مراجع المحتوى */
const COMPANY_STAFF_ROLES = ['admin', 'mod'];
const COMPANY_IDEM_HOURS = 24;   // مدة صلاحية مفتاح إعادة الإرسال
/** الدول المعتمدة في نموذج الطلب (xx: دولة أخرى) */
const COMPANY_COUNTRIES = ['sa', 'ae', 'kw', 'bh', 'qa', 'om', 'eg', 'jo', 'xx'];
const COMPANY_SERVICES = ['dev', 'con', 'trn'];
const COMPANY_TOPICS = ['dev', 'dx', 'trn', 'oth'];
const COMPANY_CONTACT_TYPES = ['inq', 'svc', 'cmp', 'sug', 'spn', 'ptn'];
const COMPANY_FILE_FIELD = ['request' => 'file', 'contact' => 'files'];
const COMPANY_FILE_LIMIT = ['request' => 1, 'contact' => 5];

/* ---------- النصوص ---------- */
const COMPANY_STRINGS = [
    'ar' => [
        'err.method'       => 'طريقة الطلب غير مسموحة.',
        'err.bad_action'   => 'الإجراء المطلوب غير معروف.',
        'err.too_large'    => 'حجم الطلب أكبر من المسموح.',
        'err.bad_name'     => 'اكتب اسمك كاملًا.',
        'err.bad_phone'    => 'اكتب رقم الجوال بالصيغة الدولية، مثل +966501234567.',
        'err.bad_email'    => 'اكتب بريدًا إلكترونيًا صحيحًا.',
        'err.bad_capacity' => 'اختر صفتك: فرد أو شركة.',
        'err.bad_company'  => 'اكتب اسم الشركة بالإنجليزية.',
        'err.bad_country'  => 'اختر الدولة.',
        'err.bad_city'     => 'اكتب اسم المدينة.',
        'err.bad_service'  => 'اختر الخدمة المطلوبة.',
        'err.bad_details'  => 'اكتب تفاصيل الطلب في 10 إلى 1000 حرف.',
        'err.bad_gender'   => 'اختر الجنس.',
        'err.bad_topic'    => 'اختر موضوع الاستشارة.',
        'err.bad_note'     => 'اكتب نبذة عن الاستشارة في 10 إلى 1000 حرف.',
        'err.bad_dur'      => 'اختر مدة الاستشارة.',
        'err.bad_date'     => 'اختر تاريخًا صحيحًا.',
        'err.bad_time'     => 'اختر وقتًا صحيحًا.',
        'err.bad_month'    => 'الشهر غير صحيح.',
        'err.bad_type'     => 'اختر نوع الرسالة.',
        'err.bad_desc'     => 'اكتب الرسالة في 10 إلى 1000 حرف.',
        'err.consent_required' => 'الموافقة على معالجة البيانات مطلوبة.',
        'err.slot_taken'   => 'هذا الموعد لم يعد متاحًا. اختر موعدًا آخر.',
        'err.file_type'    => 'نوع الملف غير مسموح. المسموح: PDF وDOC وDOCX وPNG وJPG وWebP.',
        'err.file_size'    => 'حجم الملف أكبر من 5 ميجابايت.',
        'err.files_count'  => 'عدد الملفات أكبر من المسموح.',
        'err.file_upload'  => 'تعذّر رفع الملف. أعد المحاولة.',
        'err.rate_limited' => 'طلبات كثيرة في وقت قصير. حاول مرة أخرى بعد قليل.',
        'err.bad_idem'     => 'مفتاح إعادة الإرسال غير صالح.',
        'err.consult_limit' => 'لديك حجوزات استشارة معلقة بلغت الحد الأقصى. انتظر تأكيدها أو التواصل معنا.',
        'err.storage'      => 'تعذّر حفظ المرفق الآن. أرسل الطلب بلا مرفق أو حاول لاحقًا.',
        'err.not_found'    => 'لم نجد طلبًا بهذه البيانات. تحقق من الرقم المرجعي ورمز التتبع.',
        'err.server'       => 'حدث خلل مؤقت. حاول مرة أخرى بعد قليل.',
        'err.unauthorized' => 'سجّل الدخول بحساب الفريق للمتابعة.',
        'err.forbidden'    => 'هذا الحساب لا يملك صلاحية الوصول إلى هذه الصفحة.',
        'err.bad_csrf'     => 'انتهت صلاحية الصفحة. أعد تحميلها وحاول مرة أخرى.',
        'err.bad_status'   => 'الحالة المطلوبة غير صالحة لهذا النوع.',
        'mail.brand'       => 'وصال الابتكار لتقنية المعلومات',
        'mail.subject.request' => 'استلمنا طلب الخدمة {ref}',
        'mail.subject.consult' => 'استلمنا حجز الاستشارة {ref}',
        'mail.subject.contact' => 'استلمنا رسالتك {ref}',
        'mail.hello'       => 'مرحبًا {name}،',
        'mail.body.request' => 'استلمنا طلب الخدمة، وسيراجعه فريق وصال ثم يتواصل معك على الجوال أو البريد الإلكتروني الذي كتبته.',
        'mail.body.consult' => 'استلمنا حجز الاستشارة في الموعد المذكور أدناه. يؤكد فريق وصال الموعد معك، وتجد حالته في صفحة التتبع.',
        'mail.body.contact' => 'استلمنا رسالتك، وسيراجعها فريق وصال ثم يرد عليك.',
        'mail.ref'         => 'الرقم المرجعي',
        'mail.when'        => 'الموعد',
        'mail.track'       => 'تتبع الطلب',
        'mail.track_note'  => 'احتفظ بهذا الرقم المرجعي. رابط التتبع خاص بك، فلا تشاركه مع غيرك.',
        'mail.minutes'     => '{n} دقيقة',
        'mail.riyadh'      => 'بتوقيت الرياض',
        'mail.at'          => 'الساعة',
        'mail.subject.update'      => 'تحديث على طلبك {ref}',
        'mail.body.update'         => 'تغيّرت حالة طلبك إلى: {status}.',
        'mail.subject.confirmed'   => 'تأكيد موعد استشارتك {ref}',
        'mail.body.confirmed'      => 'أكد فريق وصال موعد استشارتك، وهو مذكور أدناه.',
        'mail.subject.cancelled'   => 'إلغاء موعد استشارتك {ref}',
        'mail.body.cancelled'      => 'ألغى فريق وصال موعد الاستشارة المذكور أدناه. يمكنك حجز موعد جديد من صفحة الشركة أو التواصل معنا.',
        'mail.subject.rescheduled' => 'تعديل موعد استشارتك {ref}',
        'mail.body.rescheduled'    => 'عدّل فريق وصال موعد استشارتك إلى الموعد الجديد المذكور أدناه.',
        'mail.old_when'            => 'الموعد السابق',
        'mail.status'              => 'الحالة',
    ],
    'en' => [
        'err.method'       => 'This request method is not allowed.',
        'err.bad_action'   => 'The requested action is not recognized.',
        'err.too_large'    => 'The request is larger than allowed.',
        'err.bad_name'     => 'Enter your full name.',
        'err.bad_phone'    => 'Enter the phone number in international format, for example +966501234567.',
        'err.bad_email'    => 'Enter a valid email address.',
        'err.bad_capacity' => 'Choose your capacity: individual or company.',
        'err.bad_company'  => 'Enter the company name in English.',
        'err.bad_country'  => 'Choose the country.',
        'err.bad_city'     => 'Enter the city.',
        'err.bad_service'  => 'Choose the service you need.',
        'err.bad_details'  => 'Describe the request in 10 to 1000 characters.',
        'err.bad_gender'   => 'Choose a gender.',
        'err.bad_topic'    => 'Choose the consultation topic.',
        'err.bad_note'     => 'Describe the consultation in 10 to 1000 characters.',
        'err.bad_dur'      => 'Choose the consultation length.',
        'err.bad_date'     => 'Choose a valid date.',
        'err.bad_time'     => 'Choose a valid time.',
        'err.bad_month'    => 'The month is not valid.',
        'err.bad_type'     => 'Choose the message type.',
        'err.bad_desc'     => 'Write the message in 10 to 1000 characters.',
        'err.consent_required' => 'Consent to data processing is required.',
        'err.slot_taken'   => 'This time slot is no longer available. Choose another one.',
        'err.file_type'    => 'This file type is not allowed. Allowed: PDF, DOC, DOCX, PNG, JPG and WebP.',
        'err.file_size'    => 'The file is larger than 5 MB.',
        'err.files_count'  => 'There are more files than allowed.',
        'err.file_upload'  => 'The file could not be uploaded. Try again.',
        'err.rate_limited' => 'Too many requests in a short time. Try again in a moment.',
        'err.bad_idem'     => 'The retry key is not valid.',
        'err.consult_limit' => 'You already have the maximum number of pending consultation bookings. Wait for confirmation or contact us.',
        'err.storage'      => 'The attachment could not be saved right now. Send the request without it or try again later.',
        'err.not_found'    => 'We could not find a request with these details. Check the reference number and the tracking code.',
        'err.server'       => 'A temporary problem occurred. Try again in a moment.',
        'err.unauthorized' => 'Sign in with a team account to continue.',
        'err.forbidden'    => 'This account is not allowed to open this page.',
        'err.bad_csrf'     => 'The page has expired. Reload it and try again.',
        'err.bad_status'   => 'This status is not valid for this type.',
        'mail.brand'       => 'Wesal Innovation for Information Technology',
        'mail.subject.request' => 'We received your service request {ref}',
        'mail.subject.consult' => 'We received your consultation booking {ref}',
        'mail.subject.contact' => 'We received your message {ref}',
        'mail.hello'       => 'Hello {name},',
        'mail.body.request' => 'We received your service request. The Wesal team will review it and contact you on the phone number or email you provided.',
        'mail.body.consult' => 'We received your consultation booking for the time shown below. The Wesal team will confirm it with you, and you can follow its status on the tracking page.',
        'mail.body.contact' => 'We received your message. The Wesal team will review it and reply to you.',
        'mail.ref'         => 'Reference number',
        'mail.when'        => 'Time',
        'mail.track'       => 'Track your request',
        'mail.track_note'  => 'Keep this reference number. The tracking link is private to you, so do not share it.',
        'mail.minutes'     => '{n} minutes',
        'mail.riyadh'      => 'Riyadh time',
        'mail.at'          => 'at',
        'mail.subject.update'      => 'An update on your request {ref}',
        'mail.body.update'         => 'The status of your request is now: {status}.',
        'mail.subject.confirmed'   => 'Your consultation is confirmed {ref}',
        'mail.body.confirmed'      => 'The Wesal team confirmed your consultation, shown below.',
        'mail.subject.cancelled'   => 'Your consultation was cancelled {ref}',
        'mail.body.cancelled'      => 'The Wesal team cancelled the consultation shown below. You can book a new time from the company page or contact us.',
        'mail.subject.rescheduled' => 'Your consultation time changed {ref}',
        'mail.body.rescheduled'    => 'The Wesal team changed your consultation to the new time shown below.',
        'mail.old_when'            => 'Previous time',
        'mail.status'              => 'Status',
    ],
];

/* أسماء القيم المخزنة للبريد. شاشة الفريق تحمل أسماءها الخاصة */
const COMPANY_LABELS = [
    'ar' => [
        'service' => ['dev' => 'تطوير المنتجات الرقمية', 'con' => 'الاستشارات في التحول الرقمي', 'trn' => 'التدريب التقني'],
        'topic'   => ['dev' => 'تطوير منتج رقمي', 'dx' => 'التحول الرقمي', 'trn' => 'التدريب التقني', 'oth' => 'موضوع آخر'],
        'type'    => ['inq' => 'استفسار', 'svc' => 'طلب خدمة', 'cmp' => 'شكوى', 'sug' => 'اقتراح', 'spn' => 'طلب رعاية', 'ptn' => 'شراكة أو تعاون'],
        'country' => ['sa' => 'المملكة العربية السعودية', 'ae' => 'الإمارات العربية المتحدة', 'kw' => 'الكويت', 'bh' => 'البحرين', 'qa' => 'قطر', 'om' => 'سلطنة عُمان', 'eg' => 'مصر', 'jo' => 'الأردن', 'xx' => 'دولة أخرى'],
        'capacity' => ['self' => 'فرد', 'company' => 'شركة'],
        'gender'  => ['m' => 'ذكر', 'f' => 'أنثى'],
        'kind'    => ['request' => 'طلب خدمة', 'consult' => 'حجز استشارة', 'contact' => 'رسالة تواصل'],
        'status'  => ['received' => 'تم الاستلام', 'review' => 'قيد المراجعة', 'contacted' => 'تم التواصل', 'progress' => 'قيد التنفيذ', 'done' => 'مكتمل',
                      'booked' => 'محجوز', 'confirmed' => 'مؤكد', 'held' => 'تم الاجتماع', 'summary' => 'أُرسل الملخص', 'cancelled' => 'ملغى',
                      'routed' => 'حُوّلت للجهة المختصة', 'replied' => 'تم الرد', 'closed' => 'مغلقة'],
    ],
    'en' => [
        'service' => ['dev' => 'Digital product development', 'con' => 'Digital transformation consulting', 'trn' => 'Technical training'],
        'topic'   => ['dev' => 'Digital product development', 'dx' => 'Digital transformation', 'trn' => 'Technical training', 'oth' => 'Another topic'],
        'type'    => ['inq' => 'Inquiry', 'svc' => 'Service request', 'cmp' => 'Complaint', 'sug' => 'Suggestion', 'spn' => 'Sponsorship request', 'ptn' => 'Partnership or collaboration'],
        'country' => ['sa' => 'Saudi Arabia', 'ae' => 'United Arab Emirates', 'kw' => 'Kuwait', 'bh' => 'Bahrain', 'qa' => 'Qatar', 'om' => 'Oman', 'eg' => 'Egypt', 'jo' => 'Jordan', 'xx' => 'Another country'],
        'capacity' => ['self' => 'Individual', 'company' => 'Company'],
        'gender'  => ['m' => 'Male', 'f' => 'Female'],
        'kind'    => ['request' => 'Service request', 'consult' => 'Consultation booking', 'contact' => 'Contact message'],
        'status'  => ['received' => 'Received', 'review' => 'In review', 'contacted' => 'Contacted', 'progress' => 'In progress', 'done' => 'Done',
                      'booked' => 'Booked', 'confirmed' => 'Confirmed', 'held' => 'Held', 'summary' => 'Summary sent', 'cancelled' => 'Cancelled',
                      'routed' => 'Routed', 'replied' => 'Replied', 'closed' => 'Closed'],
    ],
];

/** خطأ مقصود: يُرمى من أي طبقة ويتحول إلى ردّ JSON عند نقطة الدخول */
class CompanyError extends Exception
{
    public string $errCode;
    public int $status;
    public ?string $field;
    public function __construct(string $code, int $status = 400, ?string $field = null)
    {
        parent::__construct($code);
        $this->errCode = $code;
        $this->status = $status;
        $this->field = $field;
    }
}

function companyLang(?string $set = null): string
{
    static $lang = 'ar';
    if ($set !== null) { $lang = $set === 'en' ? 'en' : 'ar'; }
    return $lang;
}

function companyText(string $key, array $vars = [], ?string $lang = null): string
{
    $text = COMPANY_STRINGS[$lang ?? companyLang()][$key] ?? $key;
    $map = [];
    foreach ($vars as $k => $v) { $map['{' . $k . '}'] = (string)$v; }
    return $map ? strtr($text, $map) : $text;
}

function companyLabel(string $group, string $value, string $lang): string
{
    return COMPANY_LABELS[$lang][$group][$value] ?? $value;
}

/** رد خطأ: {ok:false, error, code, field?} بلغة الطلب */
function companyFail(string $code, int $status = 400, ?string $field = null): void
{
    $body = ['ok' => false, 'error' => companyText('err.' . $code), 'code' => $code];
    if ($field !== null) { $body['field'] = $field; }
    out($body, $status);
}

/** يسجّل عطلاً بلا بيانات شخصية: اسم الصنف ورمزه فقط، فرسائل PDO قد تحمل قيماً */
function companyLog(string $tag, Throwable $e): void
{
    error_log('WESAL_COMPANY_' . $tag . ': ' . get_class($e) . ' ' . $e->getCode());
}

/* ---------- الأوقات ---------- */
function companyNow(): string { return gmdate('Y-m-d H:i:s'); }

function companyIso(?string $utc): ?string
{
    return $utc ? str_replace(' ', 'T', $utc) . 'Z' : null;
}

function companyTz(): DateTimeZone
{
    static $tz = null;
    return $tz ??= new DateTimeZone(COMPANY_TZ);
}

/* ---------- تنظيف الإدخال ---------- */
function companyStr(array $in, string $key): string
{
    $v = $in[$key] ?? '';
    if (is_bool($v)) { return $v ? '1' : ''; }
    return is_scalar($v) ? (string)$v : '';
}

/** سطر واحد بلا حروف تحكم ولا أسطر جديدة. الترميز يكون عند العرض لا هنا */
function companyLine(string $s): string
{
    $s = preg_replace('/[\x00-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]+/u', ' ', $s) ?? '';
    return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
}

function companyBlock(string $s): string
{
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]+/u', '', $s) ?? '';
    $s = preg_replace("/\n{3,}/", "\n\n", $s) ?? '';
    return trim($s);
}

function companyEsc($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function companyBool($v): bool
{
    return in_array(is_string($v) ? strtolower(trim($v)) : $v, [true, 1, '1', 'true', 'on', 'yes'], true);
}

/* ---------- التحقق ---------- */
function companyCheckName(array $in): string
{
    $name = companyLine(companyStr($in, 'name'));
    $len = mb_strlen($name);
    /* الاسم يظهر في التحية والبريد: لا روابط ولا بريد ولا أرقام فيه. يُرفض ما يشبه نطاقًا فعلًا فقط
     * (حرفان لاتينيان فأكثر متصلان ثم نقطة وحرفان صغيران فأكثر دون مسافة، أو امتداد معروف)،
     * فتُقبل «M.Ali» و«Dr.Ahmed» و«Dr. Ahmed» وتُرفض «example.com» و«www.x.sa» */
    if ($len < 2 || $len > 100 || !preg_match('/\p{L}/u', $name)
        || preg_match('/https?|www|@|\p{Nd}|:\/\//iu', $name)
        || preg_match('/[A-Za-z]{2,}\.[a-z]{2,}|\.(?:com|net|org|sa|io|co|info|me|edu|gov)(?![a-z])/u', $name)) { throw new CompanyError('bad_name', 400, 'name'); }
    return $name;
}

/** الصيغة الدولية: + ثم 8 إلى 15 رقماً لاتينياً أولها غير صفر، بلا مسافات ولا رموز */
function companyCheckPhone(array $in): string
{
    $phone = trim(companyStr($in, 'phone'));
    if (!preg_match('/^\+[1-9][0-9]{7,14}$/D', $phone)) { throw new CompanyError('bad_phone', 400, 'phone'); }
    return $phone;
}

function companyCheckEmail(array $in): string
{
    $email = mb_strtolower(trim(companyStr($in, 'email')));
    if ($email === '' || mb_strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || !preg_match('/^[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}$/D', $email)) {
        throw new CompanyError('bad_email', 400, 'email');
    }
    return $email;
}

function companyCheckChoice(array $in, string $key, array $allowed, string $code): string
{
    $v = strtolower(trim(companyStr($in, $key)));
    if (!in_array($v, $allowed, true)) { throw new CompanyError($code, 400, $key); }
    return $v;
}

/** نص حر بطول بين $min و$max. الأطول من الحد يُرفض ولا يُقصّ */
function companyCheckText(array $in, string $key, int $min, int $max, string $code): string
{
    $text = companyBlock(companyStr($in, $key));
    $len = mb_strlen($text);
    if ($len < $min || $len > $max) { throw new CompanyError($code, 400, $key); }
    return $text;
}

function companyValidateRequest(array $in): array
{
    $capacity = companyCheckChoice($in, 'capacity', ['self', 'company'], 'bad_capacity');
    $companyAr = null; $companyEn = null;
    if ($capacity === 'company') {
        $companyEn = companyLine(companyStr($in, 'company_en'));
        if (mb_strlen($companyEn) < 2 || mb_strlen($companyEn) > 120) { throw new CompanyError('bad_company', 400, 'company_en'); }
        $ar = companyLine(companyStr($in, 'company_ar'));
        if (mb_strlen($ar) > 120) { throw new CompanyError('bad_company', 400, 'company_ar'); }
        $companyAr = $ar !== '' ? $ar : null;
    }
    /* الدولة والمدينة للشركة فقط: الدولة إلزامية، والمدينة إلزامية للسعودية واختيارية لغيرها. الفرد لا يُسأل عنهما ويُحفظان فارغين */
    $country = null; $city = null;
    if ($capacity === 'company') {
        $country = strtolower(trim(companyStr($in, 'country')));
        if (!in_array($country, COMPANY_COUNTRIES, true)) { throw new CompanyError('bad_country', 400, 'country'); }
        $c = companyLine(companyStr($in, 'city'));
        if ($c !== '' && (mb_strlen($c) < 2 || mb_strlen($c) > 80)) { throw new CompanyError('bad_city', 400, 'city'); }
        if ($c === '' && $country === 'sa') { throw new CompanyError('bad_city', 400, 'city'); }
        $city = $c !== '' ? $c : null;
    }
    return [
        'kind' => 'request', 'name' => companyCheckName($in), 'phone' => companyCheckPhone($in), 'email' => companyCheckEmail($in),
        'gender' => null,
        'data' => ['capacity' => $capacity, 'company_ar' => $companyAr, 'company_en' => $companyEn, 'country' => $country,
                   'city' => $city, 'service' => companyCheckChoice($in, 'service', COMPANY_SERVICES, 'bad_service')],
        'text' => companyCheckText($in, 'details', 10, 1000, 'bad_details'),
        'consent' => companyBool($in['consent'] ?? false),
        'slot' => null,
    ];
}

/** فحص توفر الموعد نفسه في companyAssertSlotOpen() لأنه يقرأ الحجوزات */
function companyValidateConsult(array $in): array
{
    $name = companyCheckName($in);
    $gender = companyCheckChoice($in, 'gender', ['m', 'f'], 'bad_gender');
    $phone = companyCheckPhone($in);
    $email = companyCheckEmail($in);
    $topic = companyCheckChoice($in, 'topic', COMPANY_TOPICS, 'bad_topic');
    $note = companyCheckText($in, 'note', 10, 1000, 'bad_note');
    $dur = companyDurMinutes($in['dur'] ?? null);
    if ($dur === null) { throw new CompanyError('bad_dur', 400, 'dur'); }
    $date = trim(companyStr($in, 'date'));
    if (companyParseDate($date) === null) { throw new CompanyError('bad_date', 400, 'date'); }
    $timeRaw = trim(companyStr($in, 'time'));
    if (!preg_match('/^[0-9]{1,4}$/D', $timeRaw)) { throw new CompanyError('bad_time', 400, 'time'); }
    if (!companyBool($in['consent'] ?? false)) { throw new CompanyError('consent_required', 400, 'consent'); }
    return [
        'kind' => 'consult', 'name' => $name, 'phone' => $phone, 'email' => $email, 'gender' => $gender,
        'data' => ['topic' => $topic, 'dur' => (string)array_search($dur, COMPANY_DURATIONS, true)],
        'text' => $note, 'consent' => true,
        'slot' => ['date' => $date, 'start' => (int)$timeRaw, 'dur' => $dur],
    ];
}

function companyValidateContact(array $in): array
{
    if (!companyBool($in['consent'] ?? false)) { throw new CompanyError('consent_required', 400, 'consent'); }
    return [
        'kind' => 'contact', 'name' => companyCheckName($in), 'phone' => companyCheckPhone($in), 'email' => companyCheckEmail($in),
        'gender' => companyCheckChoice($in, 'gender', ['m', 'f'], 'bad_gender'),
        'data' => ['type' => companyCheckChoice($in, 'type', COMPANY_CONTACT_TYPES, 'bad_type')],
        'text' => companyCheckText($in, 'desc', 10, 1000, 'bad_desc'),
        'consent' => true,
        'slot' => null,
    ];
}

/* ---------- الجداول ---------- */
const COMPANY_SCHEMA = [
    "CREATE TABLE IF NOT EXISTS company_submissions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        kind ENUM('request','consult','contact') NOT NULL,
        ref VARCHAR(24) NOT NULL,
        token CHAR(32) NOT NULL,
        status VARCHAR(16) NOT NULL,
        lang ENUM('ar','en') NOT NULL DEFAULT 'ar',
        name VARCHAR(100) NOT NULL,
        phone VARCHAR(20) NOT NULL,
        email VARCHAR(120) NOT NULL,
        gender CHAR(1) NULL,
        data JSON NULL,
        body TEXT NOT NULL,
        consent TINYINT(1) NOT NULL DEFAULT 0,
        slot_date DATE NULL,
        slot_start SMALLINT UNSIGNED NULL,
        slot_dur SMALLINT UNSIGNED NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_company_ref (ref),
        UNIQUE KEY uq_company_token (token),
        KEY ix_company_kind_status (kind, status, created_at),
        KEY ix_company_slot (slot_date, slot_start)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS company_stages (
        submission_id INT NOT NULL,
        stage VARCHAR(16) NOT NULL,
        at DATETIME NOT NULL,
        PRIMARY KEY (submission_id, stage)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS company_files (
        id INT AUTO_INCREMENT PRIMARY KEY,
        submission_id INT NOT NULL,
        orig_name VARCHAR(160) NOT NULL,
        stored_name VARCHAR(80) NOT NULL,
        mime VARCHAR(100) NOT NULL,
        size INT UNSIGNED NOT NULL,
        created_at DATETIME NOT NULL,
        KEY ix_company_files_submission (submission_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS company_seq (
        kind CHAR(1) NOT NULL,
        year SMALLINT UNSIGNED NOT NULL,
        n INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (kind, year)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS company_day_locks (
        day DATE NOT NULL PRIMARY KEY
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS company_idem (
        key_hash CHAR(64) NOT NULL PRIMARY KEY,
        kind VARCHAR(8) NOT NULL,
        ref VARCHAR(24) NOT NULL,
        token CHAR(32) NOT NULL,
        created_at DATETIME NOT NULL,
        KEY ix_company_idem_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS company_digest (
        day DATE NOT NULL PRIMARY KEY,
        sent_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];

/** آمن للتكرار مع كل طلب. نسخته الحرفية في schema.sql للسجل */
function companyEnsureSchema(): void
{
    static $done = false;
    if ($done) { return; }
    /* استعلام واحد رخيص: يفشل إن غاب أي جدول فننشئها كلها، وإلا لا ننفذ شيئاً */
    try {
        db()->query('SELECT 1 FROM company_submissions, company_stages, company_files, company_seq, company_day_locks, company_digest, company_idem LIMIT 0');
    } catch (PDOException $e) {
        foreach (COMPANY_SCHEMA as $sql) { db()->exec($sql); }
    }
    $done = true;
}

/* ---------- المراجع والرموز ---------- */
function companyFormatRef(string $kind, int $year, int $n): string
{
    return sprintf('WSL-%s-%04d-%04d', COMPANY_KIND_PREFIX[$kind], $year, $n);
}

function companyYear(): int
{
    return (int)(new DateTimeImmutable('now', companyTz()))->format('Y');
}

/** يضمن وجود صف العدّاد قبل فتح المعاملة: إدراجه داخلها يسبب تشابك أقفال بين طلبين متزامنين */
function companySeqPrepare(string $kind, int $year): void
{
    db()->prepare('INSERT IGNORE INTO company_seq (kind, year, n) VALUES (?,?,0)')
        ->execute([COMPANY_KIND_PREFIX[$kind], $year]);
}

/** التالي في التسلسل. داخل المعاملة يحتفظ بقفل الصف حتى تنتهي فلا يتكرر رقم */
function companySeqNext(string $kind, int $year): int
{
    db()->prepare('UPDATE company_seq SET n = LAST_INSERT_ID(n + 1) WHERE kind = ? AND year = ?')
        ->execute([COMPANY_KIND_PREFIX[$kind], $year]);
    return (int)db()->query('SELECT LAST_INSERT_ID()')->fetchColumn();
}

function companyNewToken(): string { return bin2hex(random_bytes(16)); }

/* ---------- المعدّلات ---------- */
/** مفتاح العنوان للعدّادات: IPv4 كما هو، وIPv6 على بادئة /64 فلا يتحايل أحد بتبديل آخر 64 بتاً */
function companyIpKeyFor(string $ip): string
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        return 'v6:' . bin2hex(substr(inet_pton($ip), 0, 8));
    }
    return $ip;
}

function companyIpKey(): string { return companyIpKeyFor(clientIp()); }

function companyRate(string $bucket, int $max, bool $hourly): bool
{
    $window = $hourly ? date('Y-m-d H:00:00') : windowMinute();
    return hitCounter(($hourly ? 'h:' : 'm:') . $bucket, companyIpKey(), $window) <= $max;
}

/** عدّاد يومي لقيمة (بريد أو جوال) محفوظ مجزّأً فلا يُخزَّن عنوان في جدول المعدّلات */
function companyDayRateOrFail(string $bucket, string $value, int $max): void
{
    if (hitCounter('d:' . $bucket, substr(hash('sha256', mb_strtolower($value)), 0, 40), windowDay()) > $max) {
        throw new CompanyError('rate_limited', 429);
    }
}

function companyRateOrFail(string $bucket, int $max, bool $hourly): void
{
    if (!companyRate($bucket, $max, $hourly)) { throw new CompanyError('rate_limited', 429); }
}
