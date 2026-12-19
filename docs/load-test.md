# دليل التشغيل والاختبار والتحمل (`p95`/`p99`) — Artlink (Laravel + SQL Server + Redis)

يوضح هذا الدليل تشغيل حزمة **Artlink Laravel** محلياً عبر Docker، تنفيذ اختبارات Feature/Unit، وقياس زمن الاستجابة `p95`/`p99` ومعدل الأخطاء تحت ضغط متزامن قبل وبعد تفعيل الكاش.

---

## 1. تشغيل البيئة المتكاملة (`Docker Compose`)

```powershell
# 1) إنشاء ملف البيئة
Copy-Item .env.example .env

# 2) بناء وتشغيل Nginx + Laravel PHP 8.2-FPM + Queue Worker + SQL Server 2022 + Redis
docker compose up -d --build

# 3) تثبيت حزم Composer وتوليد مفتاح التطبيق
docker exec -it artlink-app composer install --no-interaction --prefer-dist
docker exec -it artlink-app php artisan key:generate

# 4) إنشاء قاعدة البيانات ArtlinkDB في SQL Server ثم تشغيل Migrations وSeeders
docker exec -i artlink-sqlserver /opt/mssql-tools18/bin/sqlcmd -S localhost -U sa -P "Artlink!Pass2026" -C -Q "IF NOT EXISTS (SELECT 1 FROM sys.databases WHERE name = N'ArtlinkDB') CREATE DATABASE [ArtlinkDB] COLLATE Arabic_100_CI_AS_SC_UTF8;"
docker exec -it artlink-app php artisan migrate --seed

# 5) تفعيل تخزين المسارات والإعدادات للإنتاج/التحمل
docker exec -it artlink-app php artisan config:cache
docker exec -it artlink-app php artisan route:cache
docker exec -it artlink-app php artisan view:cache

# 6) فحص الجاهزية (sqlsrv + Redis + X-Request-ID)
curl.exe -i -H "X-Request-ID: smoke_check_001" http://localhost:8080/health
```

---

## 2. تشغيل اختبارات Feature وUnit (`PHPUnit`)

```powershell
docker exec -it artlink-app php artisan test
```
تغطي الاختبارات:
- `Tests\Unit\ContactLinkServiceTest`: توليد روابط `wa.me` و`mailto:` ثنائية اللغة ورفض القيم غير الصالحة وحقن `\r\n`.
- `Tests\Unit\MediaServiceTest`: التحقق الفعلي من MIME ورفض SVG/PHP المتنكّر وقبول PNG الصالح.
- `Tests\Feature\CatalogApiTest`: حدود `MAX_PER_PAGE = 24`، الفرز `featured`، `ETag`/`304`، تبديل `RTL`/`LTR` والشعار `/assets/logo-artlink.svg`، `POST /api/v1/contact-clicks` (`202` + Queue)، إبطال الكاش عبر `ArtworkObserver` عند التعديل الإداري، وفحص `/health`.

---

## 3. قياس الكمون (`p95`/`p99`) تحت طلبات متزامنة

### أ) السيناريو المركّب عبر `k6` (قراءة + بحث + تتبع نقرات)
```powershell
k6 run --summary-trend-stats="avg,min,med,p(90),p(95),p(99),max" -e BASE_URL=http://localhost:8080 scripts\load-test.js
```

### ب) قياس نقاط API المنفردة عبر `wrk` و`ab`
```bash
# اختبار قراءة وفرز featured على /api/v1/artworks
wrk -t4 -c100 -d30s --latency "http://localhost:8080/api/v1/artworks?page=1&per_page=24&category_id=1&sort=featured&lang=ar"

# اختبار التصنيفات على /api/v1/categories
wrk -t4 -c100 -d30s --latency "http://localhost:8080/api/v1/categories?lang=en"

# ApacheBench لقياس p95/p99
ab -k -n 5000 -c 100 "http://localhost:8080/api/v1/artworks?page=1&per_page=24&lang=ar"
```

---

## 4. مقارنة `p95`/`p99` قبل وبعد تفعيل كاش Redis

1. **بدون كاش مشترك (Baseline):** اضبط `CACHE_STORE=array` ثم أعد `php artisan config:cache` وشغّل `k6`.
2. **مع كاش Redis + `Cache::tags`:** اضبط `CACHE_STORE=redis` ثم أعد `php artisan config:cache` وشغّل `k6`.

| المؤشر | بدون كاش (`CACHE_STORE=array`) | مع Redis (`CACHE_STORE=redis`) | الهدف المستهدف |
| --- | --- | --- | --- |
| `artlink_read_duration` (`p95` / `p99`) | يُقاس محلياً | يُقاس محلياً | `p95 < 150ms`، `p99 < 300ms` |
| `artlink_search_duration` (`p95` / `p99`) | يُقاس محلياً | يُقاس محلياً | `p95 < 250ms`، `p99 < 500ms` |
| `artlink_click_duration` (`p95` / `p99`) | يُقاس محلياً | يُقاس محلياً | `p95 < 120ms`، `p99 < 250ms` |
| معدل الأخطاء (`http_req_failed`) | يُقاس محلياً | يُقاس محلياً | `< 1%` |

---

## 5. فحص خطط التنفيذ ومراقبة SQL Server
نفّذ [execution-plan-check.sql](file:///d:/MyProject/Artlink/database/diagnostics/execution-plan-check.sql) للتحقق من استخدام الفهارس المغطّية (`IX_artworks_sqlsrv_covering_cat` و`IX_artworks_sqlsrv_covering_featured`) وخلو القوائم من `Key Lookups`.
