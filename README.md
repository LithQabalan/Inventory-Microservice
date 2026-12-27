# Inventory Service

خدمة إدارة المخزون مبنية باستخدام **Laravel 12** و**gRPC** مع قاعدة بيانات **MySQL أو SQLite**. توفر الخدمة واجهة REST لتطبيقات المنتجات والأوامر، وواجهة gRPC للحجوزات والتراجع عن الحجز باستخدام معاملات قاعدة بيانات آمنة.

## الميزات

- جلب كمية مخزون منتج واحد.
- جلب كميات عدة منتجات دفعة واحدة.
- حجز كمية منتج مع حماية من تعارض العمليات.
- إرجاع الكمية عند فشل عملية مرتبطة بالحجز.
- إنشاء مخزون جديد وتحديثه وحذفه واستعادته.
- إنشاء مخزون لعدة منتجات دفعة واحدة.
- دعم واجهة REST وواجهة gRPC من خلال نفس ملف تعريف `proto/inventory.proto`.
- تسجيل متطلبات تتبع RPC في ملف السجل الخاص بـ Laravel.

## التقنيات

- PHP 8.2+
- Laravel 12
- MySQL 8 أو SQLite
- gRPC وProtobuf
- Node.js 22 لخادم gRPC
- Docker وLaravel Sail
- PHPUnit

## بنية المشروع

```text
inventory-service/
├── app/
│   ├── Http/Controllers/InventoryGrpcController.php
│   ├── Models/Inventory.php
│   └── Grpc/Inventory/
├── database/
│   ├── migrations/
│   └── database.sqlite
├── grpc-server/
│   ├── server.js
│   └── package.json
├── proto/
│   └── inventory.proto
├── routes/
│   └── api.php
├── tests/
├── compose.yaml
├── Dockerfile
└── README.md
```

## متطلبات التشغيل

اختر أحد مساري التشغيل التاليين:

- PHP 8.2 أو أحدث وComposer وNode.js وMySQL، أو
- Docker وDocker Compose.

## إعداد المشروع للتشغيل المحلي

### 1. نسخ إعدادات البيئة

```bash
copy .env.example .env
```

في PowerShell على Windows يمكن استخدام الأمر السابق، أو:

```powershell
Copy-Item .env.example .env
```

### 2. تثبيت اعتماديات Laravel

```bash
composer install
php artisan key:generate
php artisan migrate
```

### 3. تشغيل واجهة REST

```bash
php artisan serve --host=0.0.0.0 --port=8001
```

ستكون الخدمة متاحة افتراضيًا على:

```text
http://localhost:8001
```

## التشغيل باستخدام Docker

لبناء وتشغيل خدمة Laravel داخل حاوية منفصلة:

```bash
docker build -t inventory-service .
docker run --name inventory-service -p 8001:8001 --env-file .env inventory-service
```

إذا كانت قاعدة البيانات خارج الحاوية، فيجب أن يشير `DB_HOST` إلى عنوان قابل للوصول من الحاوية وليس `localhost`، مثل اسم خدمة MySQL داخل شبكة Docker أو عنوان مضيف خارجي.

### Laravel Sail

المشروع يحتوي أيضًا على إعداد Sail في `compose.yaml` لتشغيل Laravel وMySQL وRedis وMailpit:

```bash
./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate
```

في PowerShell داخل Windows قد يكون تشغيل Sail كالتالي:

```powershell
php vendor\laravel\sail\bin\sail up -d
php vendor\laravel\sail\bin\sail artisan migrate
```

> إعداد Docker الحالي يشغل خدمة Laravel فقط. خادم gRPC هو تطبيق Node.js منفصل ويشغل باستخدام الخطوات التالية.

## تشغيل خادم gRPC

انتقل إلى مجلد خادم Node.js وثبت الاعتماديات:

```bash
cd grpc-server
npm install
```

شغّل الخادم الافتراضي على المنفذ `50051`:

```bash
node server.js
```

يقرأ الخادم إعدادات قاعدة البيانات من متغيرات البيئة التالية:

```env
GRPC_HOST=0.0.0.0:50051
INV_DB_HOST=127.0.0.1
INV_DB_PORT=3309
INV_DB_USER=root
INV_DB_PASSWORD=root
INV_DB_NAME=inventory_db2
```

في PowerShell يمكن تمرير المتغيرات مؤقتًا قبل التشغيل:

```powershell
$env:GRPC_HOST="0.0.0.0:50051"
$env:INV_DB_HOST="127.0.0.1"
$env:INV_DB_PORT="3309"
$env:INV_DB_USER="root"
$env:INV_DB_PASSWORD="root"
$env:INV_DB_NAME="inventory_db2"
node server.js
```

يجب أن يكون جدول `inventories` موجودًا في قاعدة MySQL المستخدمة من قبل خادم gRPC ويحتوي الأعمدة `id`, `product_id`, `quantity`, `created_at`, و`updated_at`.

## واجهات REST

جميع المسارات التالية تبدأ بـ `/api`.

| الطريقة | المسار | الوظيفة |
|---|---|---|
| `POST` | `/inventory/get-stock` | جلب كمية منتج واحد |
| `POST` | `/inventory/reserve` | حجز كمية منتج |
| `POST` | `/inventory/rollback` | إرجاع كمية محجوزة |
| `POST` | `/inventory/stock` | إنشاء سجل مخزون جديد |
| `POST` | `/inventory/stock/batch` | إنشاء مخزون لعدة منتجات |
| `PUT` | `/inventory/stock/{product_id}` | تحديث كمية منتج |
| `POST` | `/inventory/batch` | جلب كميات عدة منتجات |
| `DELETE` | `/inventory/stock/{product_id}` | حذف مخزون منتج |
| `POST` | `/inventory/restore` | استعادة كمية إلى مخزون منتج |

## أمثلة REST

جلب مخزون منتج:

```json
POST /api/inventory/get-stock
Content-Type: application/json

{
  "product_id": 42
}
```

حجز كمية:

```json
POST /api/inventory/reserve
Content-Type: application/json

{
  "product_id": 42,
  "quantity": 3
}
```

إرجاع كمية بعد فشل عملية مرتبطة:

```json
POST /api/inventory/rollback
Content-Type: application/json

{
  "product_id": 42,
  "quantity": 3
}
```

إنشاء مخزون لمنتج:

```json
POST /api/inventory/stock
Content-Type: application/json

{
  "product_id": 42,
  "quantity": 20
}
```

إنشاء مخزون لعدة منتجات:

```json
POST /api/inventory/stock/batch
Content-Type: application/json

{
  "records": [
    { "product_id": 42, "quantity": 20 },
    { "product_id": 99, "quantity": 8 }
  ]
}
```

جلب مخزون عدة منتجات:

```json
POST /api/inventory/batch
Content-Type: application/json

{
  "product_ids": [42, 99]
}
```

تحديث المخزون:

```json
PUT /api/inventory/stock/42
Content-Type: application/json

{
  "quantity": 50
}
```

حذف مخزون منتج:

```text
DELETE /api/inventory/stock/42
```

استعادة الكمية:

```json
POST /api/inventory/restore
Content-Type: application/json

{
  "product_id": 42,
  "quantity": 5
}
```

## واجهات gRPC

تعريف الخدمة موجود في [`proto/inventory.proto`](proto/inventory.proto).

```proto
service InventoryService {
  rpc GetStock (StockRequest) returns (StockResponse);
  rpc ReserveStock (ReserveRequest) returns (ReserveResponse);
  rpc RollbackStock (RollbackRequest) returns (RollbackResponse);
}
```

### RPC المتاحة

| RPC | الإدخال | الإرجاع |
|---|---|---|
| `GetStock` | `product_id` | `product_id`, `quantity` |
| `ReserveStock` | `product_id`, `quantity` | `success`, `message` |
| `RollbackStock` | `product_id`, `quantity` | `success` |

يستخدم الحجز والإرجاع معاملـات قاعدة البيانات و`SELECT ... FOR UPDATE` لمنع تعارض العمليات على نفس صف المخزون.

## تتبع الطلبات والسجل

يعتمد خادم gRPC على قيمة metadata باسم `x-trace-id`. إذا لم تُرسل القيمة، ينشئ الخادم معرف تتبع UUID جديدًا ويكتب نتائج العمليات في:

```text
storage/logs/laravel.log
```

كل سجل يحتوي على اسم RPC والمعاملات والنتيجة وحالة التنفيذ.

## الاختبارات

تشغيل اختبارات Laravel:

```bash
php artisan test
```

أو باستخدام PHPUnit مباشرة:

```bash
vendor/bin/phpunit
```

## الهجرة والإعداد بقاعدة البيانات

ملف الهجرة الخاص بجدول المخزون موجود في:

```text
database/migrations/2026_11_02_151850_create_inventories_table.php
```

الجدول يحتوي على:

- `id`: معرف داخلي.
- `product_id`: معرف المنتج المرتبط بالخدمة الأساسية، وهو فريد.
- `quantity`: كمية المخزون المتاحة.
- `created_at` و`updated_at`: تواريخ التحديث.

يمكن إيقاف وضع التطوير وإعادة ضبط قاعدة الاختبار باستخدام:

```bash
php artisan migrate:fresh
```

## النشر

قبل النشر:

1. أنشئ ملف `.env` للإنتاج وحدد متغيرات قاعدة البيانات الحقيقية.
2. ضع قيمة آمنة لـ `APP_KEY`.
3. عطّل وضع Debug عبر `APP_DEBUG=false`.
4. شغّل المهاجرات:

```bash
php artisan migrate --force
```

5. ابنِ صورة Docker ثم شغل الحاوية خلف Reverse Proxy أو Load Balancer عند الحاجة.

## المساهمة

1. أنشئ فرعًا جديدًا للتعديل.
2. نفّذ الاختبارات المتعلقة بالتعديل.
3. تأكد من عدم تضمين ملفات `.env` أو المفاتيح أو بيانات قاعدة البيانات الحقيقية.
4. ارفع الطلب أو ادفع التغييرات إلى GitHub.

## الترخيص

مشروع Laravel الأساسي مرخص بموجب [MIT License](https://opensource.org/licenses/MIT).
