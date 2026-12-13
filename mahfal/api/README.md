# واجهة طلبات محفل

نقطة واحدة من النطاق نفسه: `POST /api/request.php` (والتنزيل `GET` أيضًا). الردود JSON دائمًا بصيغة `{ok, ...}`، وعند الخطأ `{ok:false, error, code, field?}` ورمز HTTP مناسب. لغة الرسائل من الحقل `lang` (`ar` أو `en`).

يعمل الملف سواء كان جذر الموقع `public_html` أو `public_html/mahfal`، لأنه يحمّل `api/db.php` من جذر المستودع.

## الإجراءات

| action | الحقول | الرد |
|---|---|---|
| `create` | `requester_type` (self أو entity)، `name`، `phone`، `email`، `entity_ar` و`entity_city` (لازمان للجهة) و`entity_en`، `event_ar`، `event_en`، `event_city`، `pack` (basic أو adv أو full أو custom)، `items[]`، `days`، `msgs`، `paper`، `pvc`، `description`، `lang`، `files[]`، `website` (فخ للآلي) | `ref`، `token`، `status`، `links.view`، `links.quote` |
| `get` | `token`، `lang` اختياري | الطلب كاملًا مع `quote` و`decision` و`can_edit` |
| `update` | `token` مع حقول create نفسها، و`remove_files[]` والملفات الجديدة | `ref`، `status`، `links` |
| `file` | `token`، `file_id` | الملف للتنزيل (مرفقًا) |
| `decide` | `token`، `decision` (approve أو decline)، `reason` للرفض، `note` | `status` و`decision` |

القواعد:

- الأسعار شاملة الضريبة، والخادم يعيد حسابها دائمًا ولا يقبل مجاميع العميل. المصدر `assets/data/pricing.json`.
- الباقات بسعرها الثابت وبالمعاملات الافتراضية. الطلب المخصص ببنود يُسعَّر آليًا ويصير `quoted`. بلا بنود يبقى `received` حتى يعدّ الفريق عرضًا.
- الإقليم يُشتق من المدينة في `assets/data/cities.json` ولا يؤخذ من العميل.
- الوصف مطلوب (10 أحرف فأكثر) في الطلب المخصص، واختياري في الباقات، وأقصاه 4000.
- الملفات: 5 على الأكثر، 5 ميجابايت للواحد، الامتدادات pdf وpng وjpg وjpeg وwebp وdoc وdocx وxls وxlsx وppt وpptx، ويُفحص الامتداد والنوع الفعلي والحجم.
- التعديل مسموح في حالتي `received` و`quoted`. القرار نهائي ولا يُغيَّر.
- الدفعة الأولى: الأكبر من 50% ومن (تكلفة الجهات الخارجية ÷ الإجمالي + 10%) مقرّبة إلى مضاعف 5، بسقف 100%. الثانية هي الباقي قبل بدء الفعالية بسبعة أيام. `external_cost_estimate` يظهر في بريد الفريق وحده.
- الحدود: 6 طلبات إنشاء في الساعة لكل IP، و30 طلبًا في الدقيقة، و30 رمزًا خاطئًا في الساعة.

## الثوابت (في `api/config.php` على الخادم، وليست في المستودع)

| الثابت | الاستعمال |
|---|---|
| `MAHFAL_BASE_URL` | أساس الروابط، الافتراضي `https://mahfal.wesalinnovation.sa` |
| `MAHFAL_BANK_NAME` و`MAHFAL_BANK_ACCOUNT_NAME` و`MAHFAL_BANK_IBAN` | بيانات التحويل. تظهر في `quote.bank` لما يُعرَّف منها فقط |
| `MAHFAL_UPLOAD_DIR` | مجلد المرفقات. وإن غاب فـ `STORAGE_DIR/mahfal-uploads`، وإن غاب فمجلد النظام المؤقت (غير مناسب للإنتاج، فعرّف `STORAGE_DIR`) |
| `MAHFAL_MAIL_DEBUG_DIR` | للاختبار فقط: يكتب الرسائل ملفات eml بدل إرسالها |

البريد يستعمل `sendMail()` و`CONTACT_TO` من `api/db.php`. فشل البريد لا يفشل الطلب ويُسجَّل في سجل الأخطاء.

## الجداول

`mahfal_requests` و`mahfal_files`، ويُنشئهما `mahfalEnsureSchema()` تلقائيًا مع أول طلب (نسخة السجل في `schema.sql`).

## الفحص

```bash
php tools/check-mahfal-quote.php
```
