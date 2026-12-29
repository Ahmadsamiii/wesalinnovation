# بوابة وصال

تطبيق Laravel مستقل بقاعدة بياناته وحساباته. فيه الآن الدخول والتحقق الثنائي:
دعوة الحساب، وإعداده أول مرة، والدخول بخطوتين، واستعادة كلمة المرور.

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

لا يوجد تسجيل ذاتي. تُنشأ الحسابات بأمر، وتصل الدعوة إلى البريد الشخصي:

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

## ما يلزم قبل الإنتاج

- نطاق للبوابة يشير جذره إلى `portal/public`، مع HTTPS.
- قاعدة MariaDB خاصة بها، ونسخ احتياطي لها ولـ `APP_KEY` (كلٌّ في مكان). ضياع
  المفتاح يُبطل رموز تطبيقات التحقق.
- خادم بريد SMTP، فرموز الدخول والدعوات لا تصل بدونه.
- `APP_ENV=production` و`APP_DEBUG=false` و`SESSION_SECURE_COOKIE=true`.
- `APP_URL` بعنوان البوابة نفسه، فمنه تُبنى روابط البريد، ولا يُقبل عنوان غيره.
- مهمة مجدولة كل دقيقة: `php artisan schedule:run`. بها يُحذف سجل التدقيق بعد
  90 يومًا (المادة 76 من الدستور).

`deploy.sh` في جذر المستودع لا ينشر هذا المجلد.

## لاحقًا

رسالة SMS وواتساب تحتاج اشتراكًا عند مزوّد رسائل.
