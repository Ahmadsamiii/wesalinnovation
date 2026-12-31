# نشر بوابة وصال

البوابة تطبيق Laravel مستقل بقاعدة بيانات خاصة. ينشرها `portal/deploy.sh` وحده،
ولا يستدعيه `deploy.sh` الجذري.

## ما تجهزه قبل البدء

| المطلوب | ملاحظة |
|---|---|
| نطاق فرعي | `portal.wesalinnovation.sa` |
| قاعدة MariaDB | مستقلة، لا قاعدة الموقع ولا قاعدة مساحة العمل |
| صندوق بريد للإرسال | خادم SMTP واسم المستخدم وكلمة المرور |
| بريد مدير المشروع في الشركة | مع بريده الشخصي لتصله الدعوة |
| قالب العرض | ملف `<رمز العرض>.json`، لا يُرفع إلى المستودع |
| تواريخ الإجازات الرسمية | لا تُحسب من أيام العمل |

الخادم يحتاج PHP 8.4.1 فأحدث وcomposer 2 وrsync وcurl وgit وmysqldump.
كل الأوامر التالية على الخادم عبر SSH. لا تُكتب كلمة مرور ولا سر في المحادثة ولا
في المستودع.

## ١. النطاق وقاعدة البيانات

من hPanel: أنشئ النطاق الفرعي، وتأكد من شهادة SSL له، ثم أنشئ قاعدة بيانات
ومستخدمًا لها.

## ٢. نسخة المستودع وملف الإعدادات

نسخة مستقلة، فلا تمس نسخة الموقع العام. اكتب اسم الفرع الذي فيه البوابة، وهو
`main` بعد دمجها فيه.

```bash
git clone --branch <اسم الفرع> https://github.com/ahmadsamiii/wesalinnovation.git ~/wesal-portal/repo
mkdir -p ~/wesal-portal/shared
cp ~/wesal-portal/repo/portal/.env.example ~/wesal-portal/shared/.env
chmod 600 ~/wesal-portal/shared/.env
sed -i "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" ~/wesal-portal/shared/.env
sed -i "s|^INTAKE_SECRET=.*|INTAKE_SECRET=$(openssl rand -hex 32)|" ~/wesal-portal/shared/.env
nano ~/wesal-portal/shared/.env
```

اضبط في الملف:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://portal.wesalinnovation.sa
SESSION_SECURE_COOKIE=true
DB_CONNECTION=mariadb
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=
DB_USERNAME=
DB_PASSWORD=
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=no-reply@wesalinnovation.sa
DEPLOY_PHP_BIN=/opt/alt/php84/usr/bin/php
DEPLOY_PHP_HANDLER=application/x-httpd-alt-php84
```

بريد الشركة على Google، فاسم المستخدم هو عنوان صندوق في الشركة، وكلمة المرور
«كلمة مرور تطبيق» من حسابه، تُكتب بلا مسافات. واجعل `MAIL_FROM_ADDRESS` العنوان
نفسه أو اسمًا بديلًا له.

السطران الأخيران يثبتان PHP 8.4 لسطر الأوامر وللنطاق. احذف الأخير إن كان الموقع العام نفسه بـ 8.4
فأحدث.

أي قيمة فيها مسافة أو `#` توضع بين علامتي تنصيص، مثل `MAIL_PASSWORD="ab#cd ef"`.

قيمة `INTAKE_SECRET` نفسها تُوضع على خادم صفحة العرض، من خادم إلى خادم.
انسخ `APP_KEY` إلى مكان آمن: ضياعه يُبطل رموز تطبيقات التحقق.

## ٣. ربط مجلد النطاق

المجلد الافتراضي للنطاق الفرعي يصبح رابطًا إلى الإصدار العامل. يُحفظ القديم
باسم آخر ولا يُحذف.

```bash
mv ~/domains/wesalinnovation.sa/public_html/portal ~/wesal-portal/docroot.old
ln -s ~/wesal-portal/current/public ~/domains/wesalinnovation.sa/public_html/portal
```

إن كان مجلد النطاق في مكان آخر، فاكتب مساره في `DEPLOY_DOCROOT` داخل `.env`.

## ٤. الفحص ثم النشر

```bash
bash ~/wesal-portal/repo/portal/deploy.sh --check
```

```bash
bash ~/wesal-portal/repo/portal/deploy.sh
```

لا تتوقف البوابة أثناء النشر: يُجهَّز الإصدار الجديد كاملًا والسابق يعمل، ثم يُبدَّل
الرابط. وتُغلق البوابة ثواني فقط إن كان في الإصدار ترحيل يغيّر بيانات قائمة. والترحيل
الذي يضيف جدولًا أو عمودًا لا يعتمد عليه الإصدار السابق يُكتب في أوله هذا السطر، فلا
تُغلق له:

```php
// نشر بلا إغلاق: <السبب>
```

إن لم يجد PHP أو composer، فاكتب المسار في `DEPLOY_PHP_BIN` أو
`DEPLOY_COMPOSER_BIN` داخل `.env`.

ويسأل السكربتُ النطاقَ نفسه عن إصدار PHP الذي يشغّله، فهو غير إصدار سطر الأوامر.
لا يُعرف هذا قبل أول نشر. إن فشل أول نشر أو قال الفحص إن الإصدار أقدم من 8.4.1،
فأضف إلى `.env` ثم أعد النشر:

```ini
DEPLOY_PHP_HANDLER=application/x-httpd-alt-php84
```

## ٥. التشغيل أول مرة

من `~/wesal-portal/current`. استعمل `php` بإصدار 8.4.

انسخ قالب العرض إلى `storage/app/private/offers/`، واكتب فيه `manager.email`
ببريد مدير المشروع في الشركة. ثم ادعُ المدير أولًا وامنحه دوره، وامنح أول
مدير نظام دوره، ثم افحص القالب:

```bash
chmod 600 storage/app/private/offers/*.json
php artisan portal:invite <بريد الشركة> --personal=<البريد الشخصي> --name="الاسم" --name-en="Name" --gender=male --title="المسمى" --title-en="Title"
php artisan portal:role <بريد الشركة> projects project_manager
php artisan portal:role <بريد الشركة> admin system_admin
php artisan portal:offer-check <رمز العرض>
php artisan portal:holiday <YYYY-MM-DD> "اسم الإجازة"
```

الإعدادات محفوظة في ذاكرة التطبيق، فبعد أي تعديل لاحق على `.env`:

```bash
php artisan config:cache
```

ثم أضف من hPanel مهمة مجدولة كل دقيقة، بمسار PHP الفعلي ومسار حسابك:

```bash
cd ~/wesal-portal/current && php artisan schedule:run >/dev/null 2>&1
```

## ٦. التجربة قبل التسليم

- ادخل بحساب مدير المشروع، وتأكد من وصول رمز الدخول إلى البريد.
- تأكد من ترويسات الأمان: `curl -sI https://portal.wesalinnovation.sa/login`،
  فيكون `referrer-policy` فيها `no-referrer` و`frame-ancestors 'none'`.
- أضف سجلات SPF وDKIM وDMARC للنطاق، حتى لا يقع البريد في المزعج.
- رابط الاستقبال: `https://portal.wesalinnovation.sa/api/intake/offer-approved`.
- جرّب طلبًا واحدًا من صفحة العرض، وتأكد من المشروع وبريد المالك.
- ارفع ملفًا يقارب 20 ميجابايت.

## التحديث والتراجع والنسخ

```bash
git -C ~/wesal-portal/repo pull && bash ~/wesal-portal/repo/portal/deploy.sh
```

إن لم يرد الإصدار الجديد بعد التبديل، رجع السكربت إلى السابق وحده. ويطبع سطر
التراجع بعد كل نشر ناجح. التراجع يعيد الشيفرة، لا قاعدة البيانات. نسخة القاعدة قبل
كل نشر في `~/wesal-backups/portal`، واستعادتها تمحو ما أُدخل بعدها. تُفرَّغ القاعدة
قبلها، وإلا بقيت جداول الترحيل الأحدث ففشل النشر التالي. من `~/wesal-portal/current`:

```bash
f=~/wesal-backups/portal/db-<التاريخ>.sql.gz; gzip -t "$f" && php artisan db:wipe --force && gunzip < "$f" | mysql -u <المستخدم> -p <القاعدة>
```
 وملفات المشاريع وقوالب العروض في
`~/wesal-portal/shared/storage/app/private`، فخذ لها نسخة دورية. ولا نسخة احتياطية
بلا تجربة استعادة (المادة 77 من الدستور).

التراجع إلى إصدار أقدم من شاشات «إدارة النظام» يلزم قبله حذف دورَي `admin` و`management`،
لأن الإصدار الأقدم لا يعرفهما فتتعطل الصفحة الرئيسية لمن يحملهما:

```sql
DELETE FROM role_assignments WHERE system IN ('admin', 'management');
```

والتراجع إلى إصدار أقدم من عقود مقدمي الخدمات يلزم قبله إزالة دور الفريق وحسابات مقدمي الخدمات من
أمامه، لأنه لا يعرفهما فتتعطل صفحات المشروع والحسابات. تبقى العقود نفسها في القاعدة:

```sql
DELETE FROM project_members WHERE role = 'team';
UPDATE users SET kind = 'client', status = 'suspended' WHERE kind = 'provider';
```

وعند العودة بعده إلى الإصدار الأحدث تُعاد الحسابات والعضويات من نسخة القاعدة المأخوذة قبل التراجع.
