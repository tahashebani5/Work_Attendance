# دليل تشغيل واختبار النظام على جهاز Mac

نظام الحضور والغياب — مصلحة السجل التجاري (فرع جنزور) · قسم تقنية المعلومات

يتكوّن المشروع من ثلاثة أجزاء تعمل معًا:

| المجلد | ما هو | يعمل على |
|---|---|---|
| `backend/` | الخادم: قاعدة البيانات + واجهة API للتطبيق (`/api/v1`) + واجهة API للوحة التحكم (`/api/v1/admin`) | `http://localhost:8000` |
| `dashboard/` | لوحة تحكم المسؤولين (تطبيق ويب Laravel منفصل) — تتعامل مع البيانات **فقط** عبر الـ API | `http://localhost:8080` |
| `frontend/` | تطبيق الموظفين (Flutter) — Android و iOS | محاكي iOS / Android أو هاتف حقيقي |

```
تطبيق Flutter  ──(/api/v1 + توكن الهاتف)──┐
                                            ├──►  backend (Laravel + قاعدة البيانات)
لوحة التحكم    ──(/api/v1/admin + توكن المسؤول)┘
```

أي تغيير في لوحة التحكم (موافقة على هاتف، دوام جديد، اعتماد إجازة…) يراه التطبيق فورًا في طلبه التالي، وأي تسجيل حضور من التطبيق يظهر مباشرة في لوحة التحكم، لأن الاثنين يستخدمان نفس الخادم ونفس قاعدة البيانات.

> لوحة التحكم القديمة (صفحات `/admin` داخل الـ backend) أُزيلت، وحلّت محلها لوحة التحكم الجديدة في مجلد `dashboard/`.

---

## 1) تجهيز الجهاز (مرة واحدة)

افتح **Terminal** ونفّذ:

```bash
# Homebrew (إن لم يكن مثبتًا)
/bin/bash -c "$(curl -fsSL https://raw.githubusercontent.com/Homebrew/install/HEAD/install.sh)"

# PHP (الإصدار 8.4 أو أحدث) و Composer
brew install php composer
php -v          # يجب أن يظهر 8.4 أو أحدث
composer -V
```

> إذا ظهر إصدار أقدم من 8.4: `brew install php@8.4 && brew link --overwrite --force php@8.4` ثم افتح Terminal جديدًا.

لتطبيق الهاتف (Flutter):

```bash
brew install --cask flutter
brew install cocoapods
xcode-select --install                 # أدوات الأوامر
sudo xcodebuild -runFirstLaunch        # بعد تثبيت Xcode من App Store
flutter doctor                         # يجب أن تظهر Flutter و Xcode بعلامة ✓
```

- لمحاكي iOS: ثبّت **Xcode** من App Store.
- لمحاكي Android (اختياري): ثبّت **Android Studio** ثم من *Device Manager* أنشئ جهازًا افتراضيًا، ونفّذ `flutter doctor --android-licenses`.

---

## 2) فك ضغط المشروع

```bash
mkdir -p ~/Projects && cd ~/Projects
unzip ~/Downloads/sijil-attend.zip
cd sijil-attend
ls        # backend  dashboard  frontend  SETUP-MAC.md ...
```

---

## 3) تشغيل الخادم (backend)

سنستخدم **SQLite** (ملف واحد، لا يحتاج تثبيت MySQL) — مناسب للتجربة على جهازك.

```bash
cd ~/Projects/sijil-attend/backend
composer install
cp .env.example .env
php artisan key:generate

# قاعدة بيانات SQLite بدل MySQL
sed -i '' 's/^DB_CONNECTION=.*/DB_CONNECTION=sqlite/' .env
sed -i '' 's/^DB_DATABASE=/# DB_DATABASE=/' .env
touch database/database.sqlite

# عنوان الخادم = عنوان جهازك على الشبكة (يحتاجه الهاتف الحقيقي وروابط شاشة QR)
MAC_IP=$(ipconfig getifaddr en0); echo $MAC_IP
sed -i '' "s#^APP_URL=.*#APP_URL=http://$MAC_IP:8000#" .env

# إنشاء الجداول + حساب المسؤول + بيانات أولية
php artisan migrate --seed

# (اختياري، مُستحسن للتجربة) بيانات تجريبية لقسم تقنية المعلومات:
# 8 موظفين، حضور اليوم، خروج من المنطقة، طلبات إجازة، هاتف ينتظر الموافقة…
php artisan db:seed --class=DemoDataSeeder
```

> إذا كان `ipconfig getifaddr en0` لا يُظهر شيئًا (اتصال بكابل)، جرّب `ipconfig getifaddr en1`.

**شغّل الخادم** (اترك هذه النافذة مفتوحة):

```bash
php artisan serve --host=0.0.0.0 --port=8000
```

**في نافذة Terminal ثانية** شغّل المهام المجدولة (طلبات السيلفي، التذكيرات، الانصراف التلقائي):

```bash
cd ~/Projects/sijil-attend/backend
php artisan schedule:work
```

تحقق: افتح `http://localhost:8000` — يجب أن يظهر `{"status":"ok", ...}`.

### استخدام MySQL بدل SQLite (اختياري)

```bash
brew install mysql && brew services start mysql
mysql -u root -e "CREATE DATABASE attendance CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
cd ~/Projects/sijil-attend/backend
sed -i '' 's/^DB_CONNECTION=.*/DB_CONNECTION=mysql/' .env
sed -i '' 's/^# DB_DATABASE=.*/DB_DATABASE=attendance/' .env
php artisan migrate:fresh --seed
```

---

## 4) تشغيل لوحة التحكم (dashboard)

**في نافذة Terminal ثالثة:**

```bash
cd ~/Projects/sijil-attend/dashboard
composer install
cp .env.example .env
php artisan key:generate
php artisan serve --host=127.0.0.1 --port=8080
```

افتح المتصفح على: **http://localhost:8080**

| الحساب | البريد | كلمة المرور | يرى |
|---|---|---|---|
| مسؤول النظام | `admin@example.com` | `password` | كل الصفحات |
| مدير قسم IT (من البيانات التجريبية) | `it.manager@sijil.ly` | `password` | موظفو قسمه فقط، بدون صفحات الإعداد |

> لوحة التحكم تتصل بالخادم عبر `SIJIL_API_URL` في ملف `dashboard/.env` (القيمة الافتراضية `http://127.0.0.1:8000`). إذا كان الخادم على جهاز آخر غيّرها ثم نفّذ `php artisan config:clear`.

> غيّر كلمة مرور المسؤول قبل أي استخدام حقيقي: من أسفل القائمة الجانبية ← **كلمة المرور**.

**صفحات لوحة التحكم:** الرئيسية (مؤشرات اليوم، الخريطة المباشرة، توقيت الحضور، آخر الأحداث) · الموظفون (إضافة/تعديل، الموافقة على الهواتف، جدول دوام مؤقت، التسجيل نيابةً، قاعدة صورة الحضور الجماعية) · الطلبات · الخروج من المنطقة · صور التحقق · تسجيلات دون إنترنت · سجل الحضور (تصدير Excel/PDF/CSV) · التقرير الشهري · مناطق العمل (دائرة أو مضلّع على الخريطة + شاشة QR) · الدوامات · الأقسام · العطلات · قواعد السيلفي · الإعلانات · الإعدادات · السجل الدائم.

---

## 5) تشغيل تطبيق الهاتف (Flutter)

**في نافذة Terminal رابعة:**

```bash
cd ~/Projects/sijil-attend/frontend
flutter create --org com.attendance --project-name attendance_app --platforms android,ios .
dart run tool/setup.dart
flutter pub get
cp .env.example .env
```

### عنوان الخادم في التطبيق (`frontend/.env`)

اختر سطرًا واحدًا حسب الجهاز الذي ستجرّب عليه:

```bash
# محاكي iOS على نفس الـ Mac
sed -i '' 's#^API_URL=.*#API_URL=http://127.0.0.1:8000/api/v1#' .env

# محاكي Android
sed -i '' 's#^API_URL=.*#API_URL=http://10.0.2.2:8000/api/v1#' .env

# هاتف حقيقي على نفس شبكة الواي فاي
sed -i '' "s#^API_URL=.*#API_URL=http://$(ipconfig getifaddr en0):8000/api/v1#" .env

cat .env    # تأكد من القيمة
```

> أي تغيير في `.env` يحتاج إعادة تشغيل التطبيق (`flutter run` من جديد).

### على محاكي iOS

```bash
# أول بناء يُنشئ الملف ios/Podfile (قد يفشل هذا البناء الأول بسبب إصدار iOS — هذا طبيعي)
flutter build ios --simulator --debug

# ML Kit يحتاج iOS 15.5 أو أحدث
sed -i '' "s/^# platform :ios.*/platform :ios, '15.5'/; s/^platform :ios.*/platform :ios, '15.5'/" ios/Podfile
grep "platform :ios" ios/Podfile        # يجب أن يظهر: platform :ios, '15.5'
cd ios && pod install --repo-update && cd ..

open -a Simulator
flutter devices            # انسخ معرّف المحاكي
flutter run -d <معرّف-المحاكي>
```

### على محاكي Android

```bash
flutter emulators                       # قائمة الأجهزة الافتراضية
flutter emulators --launch <اسم-الجهاز>
flutter run -d emulator-5554
```

### على هاتف حقيقي

- **Android:** فعّل *خيارات المطور ← تصحيح USB*، صِل الهاتف بالكابل، ثم `flutter run`.
- **iPhone:** صِل الهاتف، افتح `ios/Runner.xcworkspace` في Xcode، اختر فريق التوقيع (Signing & Capabilities ← Team)، ثم `flutter run`.
- إذا ظهر طلب من macOS للسماح لـ `php` باستقبال اتصالات الشبكة، اختر **السماح**.

### تسجيل الدخول في التطبيق

| الموظف | الدخول | كلمة المرور |
|---|---|---|
| موظف تجريبي (البيانات الأولية) | `EMP001` | `password` |
| موظفو قسم IT (البيانات التجريبية) | `IT-101` … `IT-107` | `password` |
| أي موظف تضيفه من لوحة التحكم | رقمه الوظيفي أو بريده | كلمة المرور التي حددتها |

---

## 6) سيناريو اختبار متكامل (التطبيق + لوحة التحكم)

نفّذ الخطوات بالترتيب، ولوحة التحكم مفتوحة بجانب المحاكي:

1. **أضف موظفًا من لوحة التحكم:** الموظفون ← موظف جديد. أعطه منطقة العمل `مصلحة السجل التجاري - جنزور` ودوامًا يشمل الوقت الحالي (للتجربة ليلًا: أنشئ من **الدوامات** دوامًا من `00:00` إلى `23:59` بكل الأيام).
2. **سجّل الدخول في التطبيق** برقمه الوظيفي. أول هاتف يُعتمد تلقائيًا.
3. **ضع موقع المحاكي داخل منطقة العمل:**
   - iOS Simulator: قائمة *Features ← Location ← Custom Location*، وأدخل إحداثيات المنطقة (البيانات التجريبية: `32.8165` و `13.0090`).
   - Android Emulator: *⋯ Extended controls ← Location*.
   - المحاكيات تُعتبر أحيانًا "موقعًا مزيفًا". للتجربة فقط: في `backend/.env` اجعل `ATTENDANCE_BLOCK_MOCK_LOCATION=false` ثم `php artisan config:clear`.
4. **سجّل الحضور من التطبيق** ← في لوحة التحكم (الرئيسية) يظهر الموظف "داخل المنطقة" مع وقت الحضور، والصورة في *سجل الحضور ← تفاصيل اليوم*.
5. **غيّر موقع المحاكي** إلى مكان بعيد ← يطلب التطبيق سبب الخروج ← يظهر في **الخروج من المنطقة** ← اقبله أو ارفضه ← يصل إشعار للتطبيق.
6. **أرسل طلب إجازة من التطبيق** ← يظهر في **الطلبات** مع رصيد الإجازة ← وافق ← يتغير الطلب في التطبيق إلى "موافق عليه".
7. **سجّل الدخول بنفس الحساب من محاكي/هاتف آخر** ← التطبيق يرفض: "هاتف جديد" ← في **الموظفون** يظهر الهاتف بانتظار الموافقة ← وافق ← يعمل الدخول.
8. **أرسل إعلانًا** من **الإعلانات** ← يظهر في مركز الإشعارات بالتطبيق.
9. **أوقف حساب الموظف** (تعديل ← إلغاء "الحساب نشط") ← التطبيق يرفض الطلبات بعدها.
10. **صدّر التقارير:** سجل الحضور ← Excel / PDF / CSV، والتقرير الشهري.
11. **السجل الدائم ← التحقق من سلامة السجل:** يجب أن تظهر "سليم".
12. **سجّل الدخول كمدير قسم** (`it.manager@sijil.ly`): يرى موظفي قسمه فقط، وصفحة الإعدادات ممنوعة.

---

## 7) الاختبارات الآلية

```bash
# الخادم: 132 اختبارًا (منطق الحضور + واجهة API للتطبيق + واجهة API للوحة التحكم)
cd ~/Projects/sijil-attend/backend
php artisan config:clear && php artisan test

# لوحة التحكم: اختبارات الصفحات والنماذج مع API مُحاكى
cd ~/Projects/sijil-attend/dashboard
php artisan config:clear && php artisan test

# تطبيق Flutter
cd ~/Projects/sijil-attend/frontend
flutter test
```

---

## 8) واجهة API الخاصة بلوحة التحكم (`/api/v1/admin`)

تسجيل الدخول: `POST /api/v1/admin/auth/login` بالبريد وكلمة المرور ← يرجع `token`. كل الطلبات الأخرى تحتاج الترويسة `Authorization: Bearer <token>`. توكن الهاتف (من تسجيل الدخول في التطبيق) **لا يعمل** هنا، حتى لو كان صاحبه مسؤولًا.

| الطريقة | المسار | الوصف |
|---|---|---|
| GET | `auth/me` · POST `auth/logout` · PUT `auth/password` | الحساب |
| GET | `overview` · `badges` · `lookups` | الرئيسية، العدادات، القوائم المنسدلة |
| GET / POST / PUT | `employees` · `employees/{id}` | الموظفون (POST متعدد الأجزاء لرفع صورة الوجه) |
| POST | `employees/{id}/on-behalf` · `employees/{id}/assignments` · `employees/photo-rule` | تسجيل نيابةً، جدول دوام مؤقت، قاعدة الصورة |
| POST / DELETE | `devices/{id}/approve` · `devices/{id}` | الهواتف |
| GET / POST | `requests` · `requests/{id}/review` · `requests/{id}/attachment` | الطلبات |
| GET / POST | `exits` · `exits/{id}/review` | الخروج من المنطقة |
| GET | `selfies` · `photo?path=` | الصور (لا تُنشر للعامة) |
| GET | `reports/attendance` · `reports/attendance/{id}` · `reports/monthly` | التقارير، و `?export=xlsx|pdf|csv` للتصدير |
| CRUD | `locations` (+ `locations/{id}/kiosk`) · `shifts` · `policies` · `departments` · `holidays` | الإعداد (للمسؤول فقط) |
| GET / POST | `announcements` · `audit` · `audit/verify` · `offline` · `settings` | النظام (للمسؤول فقط) |

توثيق تفاعلي للـ API (على جهازك المحلي): `http://localhost:8000/docs/api`

---

## 9) حل المشاكل الشائعة

| المشكلة | الحل |
|---|---|
| لوحة التحكم: "تعذّر الاتصال بخادم النظام" | الخادم غير مشغّل. شغّل `php artisan serve --host=0.0.0.0 --port=8000` في `backend`. تحقق من `SIJIL_API_URL` في `dashboard/.env`. |
| `Your Composer dependencies require a PHP version ">= 8.4"` | حدّث PHP: `brew upgrade php` ثم افتح Terminal جديدًا. |
| المنفذ مستخدم (`Address already in use`) | `lsof -i :8000` ثم `kill <PID>`، أو استخدم منفذًا آخر. |
| التطبيق لا يتصل بالخادم من هاتف حقيقي | الهاتف والـ Mac على نفس الواي فاي، و`API_URL` فيه IP الـ Mac، والخادم يعمل بـ `--host=0.0.0.0`، واسمح لـ php في جدار الحماية (System Settings ← Network ← Firewall). |
| "It is too early to check in" | خارج وقت الدوام. أنشئ دوامًا يغطي الوقت الحالي أو انتظر بداية الدوام. |
| "Fake location" | للتجربة فقط: `ATTENDANCE_BLOCK_MOCK_LOCATION=false` في `backend/.env` ثم `php artisan config:clear`. |
| "This phone is not approved" | وافق على الهاتف من لوحة التحكم ← الموظفون. |
| تغييرات `.env` لا تظهر | `php artisan config:clear` في المجلد المعني، ثم أعد تشغيل `serve`. |
| الخريطة رمادية | خرائط OpenStreetMap تحتاج اتصالًا بالإنترنت. باقي اللوحة يعمل دونه (الخطوط ومكتبة الخرائط مضمّنة). |
| بدء من الصفر | `cd backend && php artisan migrate:fresh --seed && php artisan db:seed --class=DemoDataSeeder` |

---

## 10) قبل التشغيل الفعلي

- لا تشغّل `DemoDataSeeder` على الخادم الحقيقي.
- غيّر كلمة مرور `admin@example.com` (أو أنشئه ببريدك: `ADMIN_EMAIL` و`ADMIN_PASSWORD` في `backend/.env` قبل `migrate --seed`).
- من **مناطق العمل** حرّك المنطقة إلى موقع مبنى المصلحة الحقيقي (الإحداثيات التجريبية تقريبية).
- `APP_DEBUG=false` و HTTPS في الخادمين، و MySQL بدل SQLite.
- الإشعارات الفورية (Firebase) اختيارية — راجع `backend/README.md` و `frontend/README.md`.
