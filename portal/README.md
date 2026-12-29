# بوابة وصال

تطبيق Laravel مستقل بقاعدة بياناته وحساباته. فيه الآن الدخول والتحقق الثنائي،
والأقسام والأدوار، ونظام إدارة المشاريع.

## التشغيل محليًا (PHP 8.4)

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

## الحسابات

لا يوجد تسجيل ذاتي. تُنشأ الحسابات بأمر، وتصل الدعوة إلى البريد الشخصي. وكذلك رموز
الدخول واستعادة كلمة المرور والإشعارات. بريد الشركة للدخول وحده. فإغلاق بريد من
ترك العمل لا يمنع دخوله، ويلزم إيقاف حسابه في البوابة
بالأمر `php artisan portal:suspend name@wesalinnovation.sa`:

```bash
php artisan portal:invite name@wesalinnovation.sa --personal=name@example.com --name="الاسم" --name-en="Name" --gender=female --title="المسمى" --title-en="Title"
```

لمن فقد جواله ورموزه الاحتياطية، بعد أن يتحقق قسم تقنية المعلومات من هويته:

```bash
php artisan portal:reset-two-factor name@wesalinnovation.sa
```

## الأقسام والأدوار

```bash
php artisan portal:department legal --name="الشؤون القانونية" --name-en="Legal Affairs" --manager=name@wesalinnovation.sa
php artisan portal:member name@wesalinnovation.sa legal
php artisan portal:role name@wesalinnovation.sa finance accountant
```

`--manager=` فارغًا يعفي المدير، و`--none` يخرج العضو من قسمه، و`--revoke` يسحب
الدور. «المدير المباشر» لا يُمنح، بل يتبع إدارة القسم.

مدير النظام يتحكم في كل شيء من شاشات «إدارة النظام» (`/admin/users`): الموظفون وأدوارهم
ودعواتهم وإيقافهم، وبدلاء الأدوار، وسجل التغييرات. لا يملك هذه الصلاحية دور غيره، ولا
يوقّع بها عقدًا: التوقيع لمن مُنح دور المدير التنفيذي. أول مدير نظام يُمنح بالأمر:

```bash
php artisan portal:role name@wesalinnovation.sa admin system_admin
```

لا يُسحب دور مدير النظام ولا المدير التنفيذي من آخر من يحمله، ولا يُوقف آخر مدير نظام.

## نظام إدارة المشاريع

ينشأ المشروع من طلب موقّع يصل إلى `POST /api/intake/offer-approved`، وتُبنى مراحله
ومهامه ونقاط اعتماده من قالب العرض في `storage/app/private/offers/<رمز العرض>.json`.
القالب فيه أسعار وبيانات عميل، فيبقى على الخادم ولا يدخل المستودع.

في القالب رابطان لازمان: `gates.*.phase` رقم المرحلة التي تعتمدها النقطة، أو `null`
لنقطة الانطلاق، و`payments.*.gate` رمز النقطة التي تستحق الدفعة باعتمادها.

لا تُفتح نقطة اعتماد إلا من موعد الانطلاق ولمالك فعّل حسابه، وتبدأ مهلتها من وصول
التنبيه إليه. وإن أُوقف كل المالكين توقفت المهلة، فلا يُعتمد شيء ضمنًا.
ولمدير المشروع أن يضيف مالكًا أو يعيد من أوقفه من صفحة «المستخدمون».

```bash
php artisan portal:offer-check <رمز العرض>
php artisan portal:holiday 2027-09-23 "اليوم الوطني"
```

الأول يتحقق من القالب قبل استقبال أي اعتماد، والثاني يسجل إجازة رسمية فلا تُحسب من
أيام العمل، ومعه `--remove` لحذفها.

قبل أول طلب: ضع `INTAKE_SECRET` في ملف البيئة على الخادم، وأنشئ حساب مدير المشروع
المذكور في القالب بأمر `portal:invite`.

## ما يلزم قبل الإنتاج

- نطاق للبوابة يشير جذره إلى `portal/public`، مع HTTPS.
- قاعدة MariaDB خاصة بها، ونسخ احتياطي لها ولـ `APP_KEY` (كلٌّ في مكان). ضياع
  المفتاح يُبطل رموز تطبيقات التحقق.
- خادم بريد SMTP، فرموز الدخول والدعوات لا تصل بدونه.
- `APP_ENV=production` و`APP_DEBUG=false` و`SESSION_SECURE_COOKIE=true`.
- `APP_URL` بعنوان البوابة نفسه، فمنه تُبنى روابط البريد، ولا يُقبل عنوان غيره.
- مهمة مجدولة كل دقيقة: `php artisan schedule:run`. بها يُحذف سجل التدقيق بعد
  90 يومًا (المادة 76 من الدستور)، ويُعاد البريد الذي تعذّر، ويُنبَّه العميل قبل
  انتهاء مهلة الاعتماد وتُحسب عند انقضائها.
- حد الرفع 20 ميجابايت، ويضبطه `public/.user.ini`. إن تجاهله الخادم فاضبط
  `upload_max_filesize` و`post_max_size` على 20 و25 ميجابايت.

خطوات النشر في [DEPLOY.md](DEPLOY.md). و`deploy.sh` في جذر المستودع لا ينشر هذا المجلد.

## لاحقًا

رسالة SMS وواتساب تحتاج اشتراكًا عند مزوّد رسائل.
