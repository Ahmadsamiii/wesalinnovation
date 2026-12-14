# واجهة طلبات محفل

نقطة واحدة من النطاق نفسه: `POST /api/request.php` (والتنزيل `GET` أيضًا). الردود JSON دائمًا بصيغة `{ok, ...}`، وعند الخطأ `{ok:false, error, code, field?}` ورمز HTTP مناسب. لغة الرسائل من الحقل `lang` (`ar` أو `en`).

يعمل الملف سواء كان جذر الموقع `public_html` أو `public_html/mahfal`، لأنه يحمّل `api/db.php` من جذر المستودع.

## الإجراءات

| action | الحقول | الرد |
|---|---|---|
| `create` | `requester_type` (self أو entity)، `name`، `phone`، `email`، `entity_ar` و`entity_city` (لازمان للجهة) و`entity_en`، `event_ar`، `event_en`، `event_city`، `pack` (basic أو adv أو full أو custom)، `items[]`، `qty` (خريطة معرّف إلى رقم)، `days`، `description`، `lang`، `files[]`، `website` (فخ للآلي) | `ref`، `token`، `status`، `links.view`، `links.quote` |
| `get` | `token`، `lang` اختياري | الطلب كاملًا مع `quote` و`decision` و`can_edit` |
| `update` | `token` مع حقول create نفسها، و`remove_files[]` والملفات الجديدة | `ref`، `status`، `links` |
| `file` | `token`، `file_id` | الملف للتنزيل (مرفقًا) |
| `decide` | `token`، `decision` (approve أو decline)، `reason` للرفض، `note` | `status` و`decision` |

القواعد:

- المصدر الوحيد للأسعار `assets/data/pricing.json`، والخادم يقرؤه عند كل طلب ويعيد الحساب ولا يقبل مجاميع العميل. الإجمالي مجموع الأسعار المعروضة، والمبالغ بالريال (عدد صحيح أو منزلتان).
- `items[]` معرّفات بنود pricing.json. `qty` خريطة مثل `{"wms":20000,"hos":200,"rcp":3}`: الرسائل (wms وsms) من 1000 إلى 200000 بمضاعفات 1000، والبطاقات (pvc) والعلاقات (lan) من 1 إلى 5000، والأفراد (hos وhov وmel وmev) من 1 إلى 5000 مع أدنى البند `min`، وعدد الأشخاص في `qty.rcp` من 1 إلى 50. الناقص يأخذ الافتراضي، وكمية بند غير مختار تُهمل، ومعرّف مجهول أو بند بلا كمية (مثل `qty.site`) يُرفض.
- `days` (من 1 إلى 14، والافتراضي 2) لبندي org وrcp فقط، ويُحفظ دائمًا.
- الباقات (basic وadv وfull) بسعرها الثابت وبنودها وكمياتها من JSON. يجوز أن تحمل `items[]` و`qty` إضافية: بنود الباقة الثابتة تُهمل، وما سواها يُسعَّر ويظهر سطرًا منفصلًا بـ `extra:true`، والإجمالي = سعر الباقة + الإضافات. بند كمّي موجود في الباقة (مثل pvc في adv) تُضاف كميته فوق كمية الباقة.
- الطلب المخصص (custom) مجموع البنود المختارة ويصير `quoted`. بلا بنود يبقى `received` بلا عرض حتى يعدّ الفريق عرضًا.
- شكل العرض: `quote{number, revision, issued_at, valid_until, lines[{id,name,kind,extra,qty_text,unit_text,price}], package{key,price,list_total,saving,saving_pct}|null, total, currency, payments[{label_key,percent,amount,due_key,label,due}], first_payment_covers_external}` وتضاف `bank` للمعتمد والمنتظر القرار إن عُرّفت.
- رد `get` و`update` يعيدان الاختيار كما أُرسل: `items` (الإضافات للباقة) و`qty` (كائن) و`days`.
- أخطاء الكميات: `items` وqty وqty_msgs وqty_pvc وqty_lan وqty_guests وqty_persons وdays، مع `field` مثل `qty.hos`.
- الإقليم يُشتق من المدينة في `assets/data/cities.json` ولا يؤخذ من العميل.
- الوصف مطلوب (10 أحرف فأكثر) في الطلب المخصص، واختياري في الباقات، وأقصاه 4000.
- الملفات: 5 على الأكثر، 5 ميجابايت للواحد، الامتدادات pdf وpng وjpg وjpeg وwebp وdoc وdocx وxls وxlsx وppt وpptx، ويُفحص الامتداد والنوع الفعلي والحجم.
- التعديل مسموح في حالتي `received` و`quoted`. القرار نهائي ولا يُغيَّر.
- الدفعة الأولى: الأكبر من 50% ومن (تكلفة الجهات الخارجية ÷ الإجمالي + 10%) مقرّبة إلى مضاعف 5، بسقف 100%. الثانية هي الباقي قبل بدء الفعالية بسبعة أيام. التكلفة الخارجية تُحسب من الثابت السرّي `MAHFAL_EXTERNAL_COSTS` على الخادم (ثابتة لكل بند، ولكل 1000 رسالة، ولكل بطاقة، ونسبة من سعر بنود الفرق والضيافة)، و`external_cost_estimate` يظهر في بريد الفريق وحده.
- الحدود: 6 طلبات إنشاء في الساعة لكل IP، و30 طلبًا في الدقيقة، و30 رمزًا خاطئًا في الساعة.

## الثوابت (في `api/config.php` على الخادم، وليست في المستودع)

| الثابت | الاستعمال |
|---|---|
| `MAHFAL_BASE_URL` | أساس الروابط، الافتراضي `https://mahfal.wesalinnovation.sa` |
| `MAHFAL_BANK_NAME` و`MAHFAL_BANK_ACCOUNT_NAME` و`MAHFAL_BANK_IBAN` | بيانات التحويل. تظهر في `quote.bank` لما يُعرَّف منها فقط |
| `MAHFAL_EXTERNAL_COSTS` | تكاليف الجهات الخارجية، سرّية: مصفوفة (أو نص JSON) فيها `fixed` و`per_1000_wms` و`per_1000_sms` و`per_pvc_card` و`external_ratio`. تُحدَّد منها الدفعة الأولى. لا تُوضع في المستودع ولا في `pricing.json`. تُعرَّف الثوابت السرّية كلها في `api/config.php` أو في `api/config.mahfal.php` (يُحمَّل إن وُجد، ومحمي من الوصول ومن مزامنة النشر). إن غابت فالدفعة الأولى الحد الأدنى 50% |
| `MAHFAL_UPLOAD_DIR` | مجلد المرفقات. وإن غاب فـ `STORAGE_DIR/mahfal-uploads`، وإن غاب فمجلد النظام المؤقت (غير مناسب للإنتاج، فعرّف `STORAGE_DIR`) |
| `MAHFAL_MAIL_DEBUG_DIR` | للاختبار فقط: يكتب الرسائل ملفات eml بدل إرسالها |

البريد يستعمل `sendMail()` و`CONTACT_TO` من `api/db.php`. فشل البريد لا يفشل الطلب ويُسجَّل في سجل الأخطاء.

## الجداول

`mahfal_requests` و`mahfal_files`، ويُنشئهما `mahfalEnsureSchema()` تلقائيًا مع أول طلب (نسخة السجل في `schema.sql`). عروض النموذج القديم المنتظرة قرارًا (أسطرها بلا `extra`) تعود إلى `received` تلقائيًا لتُسعَّر من جديد.

## الفحص

```bash
php tools/check-mahfal-quote.php
```
