<div align="center">

# 💼 LuxeInventory — نظام إدارة مخازن بذكه… وبهيبة كمان

**«المخزن اللي بيتحكم فيه Excel sheet… مخزن بيموت بالبطيء.»**

عمود ناقص، عمود زايد، وموظف عمل Copy/Paste على صف غلط → **قيمة مخزون
وهمية بملايين**. LuxeInventory نظام إدارة مخازن كامل بـ PHP + MySQL:
صلاحيات، تنبيهات نقص مخزون، سجل نشاطات مين عمل إيه امتى، وواجهة
Dark/Gold تليق باسم **Luxe**.

![Luxe Dashboard](docs/screenshots/02b-dashboard-dark.png)

[![PHP](https://img.shields.io/badge/PHP-8.x-777BB4?logo=php&logoColor=white)](#)
[![MySQL](https://img.shields.io/badge/MySQL-8.0-4479A1?logo=mysql&logoColor=white)](#)
[![PDO](https://img.shields.io/badge/DB%20Layer-PDO%20Prepared%20Statements-orange)](#)
[![Security](https://img.shields.io/badge/Security-CSRF%20%2B%20bcrypt%20%2B%20Roles-brightgreen)](#)
[![No Framework](https://img.shields.io/badge/Dependencies-ZERO%20—%20pure%20PHP%20%2B%20CSS-blue)](#)

</div>

---

## 📖 القصة — ليه المشروع ده موجود؟

المشروع ده بدأ كـ **تطبيق قاعدة بيانات حقيقي**: بدل ما الـ ERD يفضل على الورق،
حوّلناه لنظام يشتغل فعليًا — من التصميم (ERD) للسكيما (٧ جداول مترابطة)
لواجهة المستخدم النهائية.

> **الفلسفة: أي نظام مخازن محترم لازم يقدر يجاوب على ٣ أسئلة:
> عندك قد إيه؟… ناقص إيه؟… ومين عمل كده؟**

LuxeInventory بيجاوب على التلاتة:

| السؤال | الإجابة في النظام |
|---|---|
| **عندك قد إيه؟** | Dashboard فيه قيمة المخزون اللحظية + Products by Category chart |
| **ناقص إيه؟** | Low Stock Alert تلقائي — أي منتج تحت الـ reorder level يطلع في وجهك |
| **مين عمل كده؟** | **Activity Logs** لكل عملية + **Inventory Transactions** بتاريخ وسعر وكمية ورقم مرجعي |

---

## 📸 الجولة

### تسجيل دخول — ثيم Dark/Luxe بضغطة
![Login](docs/screenshots/00-login-dark.png)

### الـ Dashboard — الـ KPIs الأربعة اللي أي مدير مخزن محتاجها
![Dashboard](docs/screenshots/02-dashboard.png)

### المنتجات — بحث، فلترة، تعديل، حذف… بالكامل
![Products](docs/screenshots/03-products.png)

### إضافة منتج — فورم كامل بكل المواصفات
![Add Product](docs/screenshots/04-add-product.png)

### Categories — تصنيفات ملونة بأيقونات
![Categories](docs/screenshots/05-categories.png)

### Transactions — كل حركة مخزون موثقة: IN / OUT / ADJUSTMENT
![Transactions](docs/screenshots/06-transactions.png)

### Users — ٣ أدوار بصلاحيات مختلفة
![Users](docs/screenshots/07-users.png)

### Activity Logs — مين، عمل إيه، امتى… ومين راقبه 😉
![Activity Logs](docs/screenshots/08-activity-logs.png)

---

## 🛡️ الأمان — مش شكلي

| الطبقة | التنفيذ |
|---|---|
| 🔐 **Passwords** | `password_hash()` (bcrypt) — مفيش نص صريح في الداتابيز أبدًا |
| 🎭 **Sessions** | `session_start()` + فحص الدور في كل صفحة وكل Action |
| 🛡️ **SQL Injection** | **PDO Prepared Statements** في 100% من الاستعلامات — صفر string concatenation في الـ queries |
| 🧨 **CSRF** | كل Forms (login/create/edit/delete) محمية بـ `csrf_token` متتحقق قبل أي كتابة |
| 👮 **XSS** | `sanitize()` + `htmlspecialchars()` على كل المخرجات |
| 🚪 **Role Gates** | `hasRole('admin')` / manager / staff — حذف المستخدمين للأدمن بس، والمخزون للمانجر+ |
| 📝 **Audit Trail** | كل عملية كتابة بتتسجل في `activity_logs` — الحذف نفسه متسجل |

---

## 🗄️ قاعدة البيانات — ٧ جداول مترابطة

```
users ─────┐
           ├── inventory_transactions ──┐
suppliers ─┤                            ├── products ── categories
           │                            │
           └────── activity_logs ◄──────
                        settings
```

| الجدول | الدور |
|---|---|
| `users` | ٣ أدوار: admin / manager / staff + bcrypt hashes |
| `products` | SKU، سعر بيع/تكلفة، مخزون، reorder level، موقع، مورد |
| `categories` | تصنيف ملون + أيقونة + عداد منتجات حي |
| `suppliers` | بيانات الموردين للمشتريات |
| `inventory_transactions` | IN / OUT / ADJUSTMENT بقيمة إجمالية ورقم مرجعي ومين عملها |
| `activity_logs` | سجل كل الأحداث — الـ audit trail الكامل |
| `settings` | إعدادات النظام |

📐 **الـ ERD الرسمي** في مجلد [erd/](erd/) — التصميم اللي اتبنى منه الكود.

---

## 🏗️ الأركيتيشر — ملف واحد، نظام كامل

```
luxe-inventory-management-system/
├── index.php      ← 🎯 التطبيق الكامل: Router + Auth + CRUD + UI
├── db_connect.php ← طبقة PDO + Failover (socket → TCP) + helpers
├── style.css      ← الثيم الذهبي + Dark Mode + Responsive
├── database.sql   ← السكيما + seed data (شغّل مرة واحدة)
└── erd/           ← مخطط قاعدة البيانات
```

**ليه ملف واحد؟** لأنه مشروع تعليمي مقصود: كل الـ logic — الـ router بـ `?page=`،
الـ role checks، الـ CSRF، والـ views — في مكان واحد عشان القراءة والمراجعة الأكاديمية.
الهيكل الداخلي organized بدوال واضحة: `getDBConnection()` / `executeQuery()` / `hasRole()`.

---

## 🧰 Tech Stack

| الطبقة | الأداة | ليه؟ |
|---|---|---|
| Backend | **PHP 8** (procedural + PDO) | بدون framework — كل سطر مفهوم ومراجع |
| Database | **MySQL 8** | Foreign Keys + Transactions حقيقية |
| Frontend | **HTML + CSS3 + Vanilla JS** | ثيم Luxe مخصص بالكامل — بدون مكتبات |
| Security | password_hash / CSRF / Sessions | طبقات أمان معيارية |
| Charts | CSS Bar Charts native | خفيف، بدون مكتبات تقيلة |

---

## 🚀 التشغيل في ٣ خطوات

> **One click, macOS/Linux:** double-click `start.command` — it installs what is missing, starts the server on port 8888 and opens the browser. `stop.command` shuts it down.

```bash
# 1) ارفع MySQL (أي طريقة: MAMP / XAMPP / Docker)
docker run -d --name luxe_mysql -p 8889:3306 \
  -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=inventory_db mysql:8

# 2) استورد السكيما + الـ seed data
mysql -h 127.0.0.1 -P 8889 -uroot -proot inventory_db < database.sql

# 3) شغل السيرفر
php -S 127.0.0.1:8888
# → http://127.0.0.1:8888
```

> 💡 لو MySQL عندك على بورت تاني، عدّل `$port` و `$socket` في أول `db_connect.php`.

### 👤 حسابات تجريبية

| الدور | اليوزر | الباسورد |
|---|---|---|
| Admin | `admin` | `admin123` |
| Manager | `manager` | `admin123` |
| Staff | `staff` | `admin123` |

---

<div align="center">

**LuxeInventory** — لأن المخزون مش أرقام في شيت… المخزون فلوس بتتحرك، والفلوس محتاجة حارس. 💼✨

Built by **Ahmed Anter** · [anter-vip](https://github.com/anter-vip)

</div>
