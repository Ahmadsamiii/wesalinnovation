# نشر بوابة وصال

البوابة تطبيق Laravel مستقل بقاعدة بيانات خاصة. ينشرها `portal/deploy.sh` وحده،
ولا يستدعيه `deploy.sh` الجذري.

## ما تجهزه قبل البدء

| المطلوب | ملاحظة |
|---|---|
| نطاق فرعي | المقترح `portal.wesalinnovation.sa` |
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
MAIL_HOST=
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=no-reply@wesalinnovation.sa
```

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

إن لم يجد PHP أو composer، فاكتب المسار في `DEPLOY_PHP_BIN` أو
`DEPLOY_COMPOSER_BIN` داخل `.env`.

## ٥. التشغيل أول مرة

من `~/wesal-portal/current`. استعمل `php` بإصدار 8.4.

انسخ قالب العرض إلى `storage/app/private/offers/`، واكتب فيه `manager.email`
ببريد مدير المشروع في الشركة، ثم:

```bash
chmod 600 storage/app/private/offers/*.json
php artisan portal:offer-check <رمز العرض>
php artisan portal:invite <بريد الشركة> --personal=<البريد الشخصي> --name="الاسم" --name-en="Name" --gender=male --title="المسمى" --title-en="Title"
php artisan portal:holiday <YYYY-MM-DD> "اسم الإجازة"
```

ثم أضف من hPanel مهمة مجدولة كل دقيقة، بمسار PHP الفعلي ومسار حسابك:

```bash
cd ~/wesal-portal/current && php artisan schedule:run >/dev/null 2>&1
```

## ٦. التجربة قبل التسليم

- ادخل بحساب مدير المشروع، وتأكد من وصول رمز الدخول إلى البريد.
- أضف سجلات SPF وDKIM وDMARC للنطاق، حتى لا يقع البريد في المزعج.
- رابط الاستقبال: `https://portal.wesalinnovation.sa/api/intake/offer-approved`.
- جرّب طلبًا واحدًا من صفحة العرض، وتأكد من المشروع وبريد المالك.
- ارفع ملفًا يقارب 20 ميجابايت.

## التحديث والتراجع والنسخ

```bash
git -C ~/wesal-portal/repo pull && bash ~/wesal-portal/repo/portal/deploy.sh
```

يطبع السكربت سطر التراجع بعد كل نشر. نسخة القاعدة قبل كل نشر في
`~/wesal-backups/portal`. وملفات المشاريع وقوالب العروض في
`~/wesal-portal/shared/storage/app/private`، فخذ لها نسخة دورية. ولا نسخة احتياطية
بلا تجربة استعادة (المادة 77 من الدستور).
