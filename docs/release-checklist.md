# قائمة جاهزية الإطلاق الإنتاجي والمراقبة والتراجع — Artlink (Laravel + SQL Server)

يغطي هذا الدليل إعدادات الإنتاج لمنصة **Artlink** (`Laravel 11+`، `PHP 8.2+`، `SQL Server sqlsrv`، `Redis`)، تشغيل ومراقبة عمّال الطوابير (`media` / `analytics`)، مراقبة زمن `sqlsrv`، اختبارات ما بعد النشر (`Smoke Tests`)، النسخ الاحتياطي، وخطة التراجع السريع (`Rollback`).

---

## 1. إعدادات الإنتاج والأمان قبل النشر

- [ ] **تعطيل التصحيح:** `APP_ENV=production`، `APP_DEBUG=false`، `display_errors = Off`، `expose_php = Off`.
- [ ] **تدوير الأسرار:** `APP_KEY`، `ARTLINK_ADMIN_TOKEN`، `ARTLINK_CSRF_SECRET`، `ARTLINK_UPLOAD_TOKEN`، `ARTLINK_IP_HASH_SALT`، `DB_PASSWORD`، و`REDIS_PASSWORD`.
- [ ] **اتصال `sqlsrv` (`Read/Write` + `Pooling` + `Timeouts`):**
  - ضبط `DB_HOST`/`DB_PORT` للكتابة و`DB_READ_HOST`/`DB_READ_PORT` لنسخة القراءة مع `DB_CONNECTION_POOLING=true`.
  - ضبط `DB_LOGIN_TIMEOUT=5`، `DB_QUERY_TIMEOUT=5`، و`DB_LOCK_TIMEOUT_MS=3000`.
  - تفعيل `DB_ENCRYPT=yes` و`DB_TRUST_SERVER_CERTIFICATE=false` بشهادة موثوقة.
- [ ] **الكاش ومنع الانهيار (`Cache Stampede`):**
  - ضبط `CACHE_STORE=redis`، `REDIS_TIMEOUT=1.0`، `REDIS_READ_TIMEOUT=1.0`.
  - التحقق من تفعيل `ARTLINK_CACHE_JITTER_PERCENT=15`، `ARTLINK_CACHE_LOCK_SECONDS=10`، `ARTLINK_CACHE_LOCK_WAIT_SECONDS=3`.
- [ ] **التخزين والـ `CDN`:** ضبط `MEDIA_DISK` و`MEDIA_CDN_URL` وترويسة `MEDIA_CACHE_CONTROL="public, max-age=31536000, immutable"`.
- [ ] **إخفاء الأسرار و`CORS`/`CSRF`:** التحقق من `CORS_ALLOWED_ORIGINS` ومن تسجيل `ConfigureStructuredLogger` (`RedactSensitiveProcessor`) في `config/logging.php`.

---

## 2. بوابة التحقق النهائية قبل التسليم والترحيل

1. تشغيل بوابة التسليم الشاملة:
   ```powershell
   .\scripts\release-gate.ps1
   # أو داخل Docker/Linux (تشغّل php -l، الفحص المعماري، PHPUnit، وartlink:preflight):
   docker exec -it artlink-app bash scripts/release-gate.sh
   ```
2. أخذ نسخة احتياطية إلزامية والتحقق منها قبل `migrate`:
   ```sql
   BACKUP DATABASE [ArtlinkDB]
   TO DISK = N'/var/opt/mssql/backups/ArtlinkDB_pre_release_YYYYMMDD_HHMM.bak'
   WITH COMPRESSION, CHECKSUM, STATS = 10;
   GO
   RESTORE VERIFYONLY
   FROM DISK = N'/var/opt/mssql/backups/ArtlinkDB_pre_release_YYYYMMDD_HHMM.bak'
   WITH CHECKSUM;
   GO
   ```
3. تطبيق الترحيلات وتحديث كاش Laravel:
   ```bash
   php artisan migrate --force
   php artisan artlink:preflight --strict
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

---

## 3. تشغيل ومراقبة عمّال الطوابير (`queue-media` و`queue-analytics`)

يجب فصل عمّال الطوابير تماماً حتى لا تؤثر معالجة الصور على استجابة API أو تسجيل النقرات:

```bash
# عبر Docker Compose:
docker compose up -d app nginx queue-media queue-analytics

# أو عبر Supervisor (أوامر التشغيل المعزولة):
php artisan queue:work redis --queue=media --tries=4 --timeout=45 --sleep=1 --max-time=3600
php artisan queue:work redis --queue=analytics --tries=3 --timeout=10 --sleep=1 --max-time=3600
```

### مراقبة `failed_jobs` وإعادة التشغيل المحدود الآمن
```bash
# فحص عدد المهام الفاشلة لكل طابور (يخرج برمز خطأ عند بلوغ العتبة)
php artisan artlink:queue-monitor --alert-threshold=25

# إعادة تشغيل دفعة محدودة وآمنة لطابور analytics (الحد الأقصى الصارم 50)
php artisan artlink:queue-monitor --retry-queue=analytics --max-batch=20
```
- بعد كل نشر جديد أرسل إشارة إعادة تشغيل آمنة للعمّال: `php artisan queue:restart`.

---

## 4. مراقبة `/health` وزمن استجابة `sqlsrv`

1. **فحص الجاهزية:**
   ```bash
   curl -i -H "X-Request-ID: prod_health_001" https://your-domain/health
   ```
   - المؤشر المطلوب: `200 OK`، `status: "ready"`، `checks.database.latency_ms < 250`، `checks.cache.latency_ms < 50`، وتطابق `X-Request-ID`.
2. **مراقبة SQL Server (خلو الخطط من `Key Lookups` و`CONVERT_IMPLICIT`):**
   ```sql
   SELECT TOP (10)
       qs.execution_count,
       CAST(qs.total_elapsed_time / 1000.0 / qs.execution_count AS DECIMAL(10, 2)) AS avg_ms,
       qs.total_logical_reads / qs.execution_count AS avg_logical_reads,
       SUBSTRING(st.text, (qs.statement_start_offset / 2) + 1, 220) AS sql_snippet
   FROM sys.dm_exec_query_stats AS qs
   CROSS APPLY sys.dm_exec_sql_text(qs.sql_handle) AS st
   WHERE st.dbid = DB_ID()
   ORDER BY avg_ms DESC;
   ```
   ونفّذ [execution-plan-check.sql](file:///d:/MyProject/Artlink/database/diagnostics/execution-plan-check.sql) للتحقق من `user_lookups = 0` على الفهارس المغطّية الستة (`artworks`، `categories`، `designers`، `contact_channels`).
3. **مراقبة `Server-Timing` والسجلات المنظّمة:** تحقق من `repository_ms`، `service_ms`، و`cache_hit_ratio` داخل `storage/logs/artlink.jsonl` عبر `request_id`.

---

## 5. جدول صيانة فهارس SQL Server وإجراءات التحقق بعد التحديث

### أ) جدول الصيانة الدورية للفهارس ([sqlsrv-index-maintenance.md](file:///d:/MyProject/Artlink/docs/sqlsrv-index-maintenance.md))

| الدورية | الإجراء | المعيار / الأداة |
| --- | --- | --- |
| يومياً | مراجعة سجلات `database.slow_query` (`DB_SLOW_QUERY_MS=150`) | `storage/logs/artlink.jsonl` عبر `request_id` |
| أسبوعياً | قياس التجزئة ومساحة الفهارس المغطّية السبعة | [index-maintenance.sql](file:///d:/MyProject/Artlink/database/diagnostics/index-maintenance.sql) (`5%–30%` -> `REORGANIZE`، `>30%` -> `REBUILD`) |
| أسبوعياً | تحديث الإحصاءات بعد `REORGANIZE` | `UPDATE STATISTICS dbo.artworks WITH SAMPLE 50 PERCENT;` |
| أسبوعياً | تدقيق تطابق سجلات `sqlsrv` مع ملفات التخزين/CDN | `php artisan artlink:media-audit --check-cdn --strict` |
| شهرياً | اختبار استعادة النسخة الاحتياطية على بيئة Staging | `RESTORE VERIFYONLY` + استعادة تجريبية كاملة |

### ب) إجراءات التحقق بعد كل تحديث (`Post-Update Verification`)
1. التحقق من حالة الترحيلات، الفهارس، الكاش، وتجميع النقرات (`rollups`):
   ```bash
   php artisan migrate:status
   php artisan artlink:preflight --strict
   php artisan artlink:media-audit --strict
   php artisan artlink:rollup-clicks --days=2
   php artisan artlink:queue-monitor --alert-threshold=25
   ```
   - تحقق من استجابة تقرير النقرات المجمّع بدور `analytics_viewer`:
     ```bash
     curl -i -H "Authorization: Bearer $ARTLINK_ANALYST_TOKEN" "https://your-domain/api/admin/analytics/rollups?days=7"
     ```
2. تنفيذ اختبارات الدخان الحية مباشرة على عنوان الإنتاج (`Smoke Tests`):
```powershell
.\scripts\predeploy.ps1 -BaseUrl https://your-domain
# أو على Linux:
BASE_URL=https://your-domain bash scripts/predeploy.sh
```
يتحقق الاختبار من:
- [ ] `GET /health` يعيد `200 OK` وحالة `ready` وصدى `X-Request-ID`.
- [ ] `GET /api/v1/artworks?per_page=999&sort=featured&lang=ar` يقيّد `meta.per_page <= 24` ويعيد `ETag` و`Vary: Accept-Language` وحقول `thumbnail_srcset`/`thumbnail_sizes`.
- [ ] تكرار الطلب مع `If-None-Match` يعيد `304 Not Modified`.
- [ ] `POST /api/v1/contact-clicks` يعيد `202 Accepted` دون تعطيل ويُدرج في طابور `analytics`.
- [ ] `GET /?lang=ar` يحتوي `dir="rtl"` و`GET /?lang=en` يحتوي `dir="ltr"` مع الشعار `/assets/logo-artlink.svg` وتبديل اللغة مع الحفاظ على معاملات البحث.

---

## 6. سياسة النسخ الاحتياطي التفاضلي واختبار التراجع (`Rollback Drill`)

### أ) النسخ الاحتياطي الكامل والتفاضلي وسجل المعاملات (Full Recovery Model)
- **Full Backup:** يومياً (`02:00 UTC`) مع `COMPRESSION, CHECKSUM`.
- **Differential Backup (كل 6 ساعات وقبل التحديثات الخفيفة):**
  ```sql
  BACKUP DATABASE [ArtlinkDB]
  TO DISK = N'/var/opt/mssql/backups/ArtlinkDB_diff_YYYYMMDD_HHMM.bak'
  WITH DIFFERENTIAL, COMPRESSION, CHECKSUM, STATS = 10;
  GO

  RESTORE VERIFYONLY
  FROM DISK = N'/var/opt/mssql/backups/ArtlinkDB_diff_YYYYMMDD_HHMM.bak'
  WITH CHECKSUM;
  GO
  ```
- **Transaction Log Backup:** كل 15 دقيقة لتمكين الاستعادة لنقطة زمنية دقيقة (`Point-in-Time Recovery`).

### ب) التراجع السريع (`Fast Rollback < 2m`) واختبار التراجع الدوري (`Rollback Drill`)
1. إعادة نشر وسم الصورة المستقر السابق لـ `app` و`queue-media` و`queue-analytics` و`nginx` مع `php artisan queue:restart`.
2. تنظيف وإعادة بناء كاش الإعدادات: `php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache`.
3. عند الحاجة لاستعادة قاعدة البيانات من نسخة كاملة + تفاضلية (`NORECOVERY` ثم `RECOVERY`):
   ```sql
   USE [master];
   ALTER DATABASE [ArtlinkDB] SET SINGLE_USER WITH ROLLBACK IMMEDIATE;
   RESTORE DATABASE [ArtlinkDB] FROM DISK = N'/var/opt/mssql/backups/ArtlinkDB_full.bak' WITH REPLACE, NORECOVERY;
   RESTORE DATABASE [ArtlinkDB] FROM DISK = N'/var/opt/mssql/backups/ArtlinkDB_diff.bak' WITH RECOVERY;
   ALTER DATABASE [ArtlinkDB] SET MULTI_USER;
   GO
   ```
4. **اختبار التراجع الشهري (`Staging Rollback Drill`):** استعد آخر نسخة `Full + Differential` على بيئة Staging، شغّل `php artisan artlink:preflight --strict` ثم `bash scripts/predeploy.sh` مع `BASE_URL` للتحقق من سلامة `GET /health`، `GET /api/v1/artworks`، و`GET /api/admin/analytics/rollups`.

---

## 7. التحقق من تنظيف البيانات الخام، `CDN`، وبوابة الإطلاق النهائية (`Go-Live Gate`)

### أ) التحقق من أرشفة وتنظيف البيانات الخام وسجل التدقيق
```bash
# تجميع آخر يومين وتنظيف الأحداث الخام الأقدم من 90 يوماً (فقط للأيام المؤكّدة في rollups)
php artisan artlink:rollup-clicks --days=2 --prune-days=90
```
- تحقق من وجود سجل التدقيق المختصر في `dbo.admin_audit_logs`:
  ```sql
  SELECT TOP (20) actor_role, action, target_type, target_id, request_id, created_at
  FROM dbo.admin_audit_logs
  ORDER BY created_at DESC;
  ```

### ب) التحقق من `CDN` والوسائط اليتيمة وإعادة توليد `srcset`
```bash
# 1) فحص التطابق بين سجلات sqlsrv وملفات التخزين/CDN
php artisan artlink:media-audit --check-cdn --strict

# 2) معاينة الملفات اليتيمة ثم تنظيفها بأمان (يحمي الرفوعات الجارية الأحدث من 60 دقيقة)
php artisan artlink:media-cleanup --dry-run
php artisan artlink:media-cleanup --min-age-minutes=60

# 3) إعادة توليد انتقائية لـ srcset لأي أعمال ناقصة النسخ المتجاوبة
php artisan artlink:media-regenerate --limit=25
```

### ج) بوابة جاهزية الإنتاج النهائية (`Go-Live Gate Sign-Off`)
- [ ] نجاح `.\scripts\predeploy.ps1 -BaseUrl https://your-domain` (أو `BASE_URL=https://your-domain bash scripts/predeploy.sh`) بدون أخطاء.
- [ ] نجاح `php artisan artlink:preflight --strict` (تطابق الجداول الـ 8 والفهارس المغطّية الـ 7 والكاش).
- [ ] التحقق من وجود `Content-Security-Policy` مع `'nonce-...'` وخلوّه من `'unsafe-inline'` وعمل خطوط `Cairo`/`IBM Plex Sans Arabic` وروابط واتساب والبريد المباشرة دون أخطاء في Console.
- [ ] التحقق من عمل `queue-media` و`queue-analytics` وعدم وجود تراكم في `failed_jobs` عبر `php artisan artlink:queue-monitor`.
- [ ] تأكيد اكتمال النسخة الاحتياطية `Full + Differential` والتحقق بـ `RESTORE VERIFYONLY` قبل تحويل حركة المرور.
