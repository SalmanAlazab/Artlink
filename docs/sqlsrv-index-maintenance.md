# صيانة فهارس SQL Server وقياس المساحة والتجزئة — Artlink

يوضح هذا الدليل كيفية قياس مساحة وتجزئة الفهارس المغطّية (`INCLUDE`) في قاعدة بيانات `ArtlinkDB` وتنفيذ صيانة دورية آمنة (`REORGANIZE` / `REBUILD`).

---

## 1. قياس المساحة ونسبة التجزئة (`Fragmentation`)

نفّذ السكربت التشخيصي [index-maintenance.sql](file:///d:/MyProject/Artlink/database/diagnostics/index-maintenance.sql) أسبوعياً في نافذة الصيانة:
```powershell
sqlcmd -S $env:DB_HOST -U $env:DB_USERNAME -P $env:DB_PASSWORD -i database\diagnostics\index-maintenance.sql
```

يعتمد السكربت على `sys.dm_db_index_physical_stats(..., 'LIMITED')` (قراءة خفيفة لا تستهلك I/O عالياً) مع `sys.allocation_units` لحساب `size_mb` و`page_count` و`fragmentation_pct`.

---

## 2. مصفوفة قرار الصيانة الدورية

| عدد الصفحات (`page_count`) | نسبة التجزئة (`avg_fragmentation_in_percent`) | الإجراء الموصى به | التأثير على القراءات |
| --- | --- | --- | --- |
| `< 1000` صفحة | أي نسبة | **لا إجراء (`SKIP`)** | الفهرس صغير ومقيم بالذاكرة |
| `>= 1000` صفحة | `< 5%` | **سليم (`HEALTHY`)** | لا يحتاج صيانة |
| `>= 1000` صفحة | `5% – 30%` | **`ALTER INDEX ... REORGANIZE`** | عملية Online خفيفة دون حجب القراءات |
| `>= 1000` صفحة | `> 30%` | **`ALTER INDEX ... REBUILD`** | أضف `ONLINE = ON` في Enterprise أو نفّذها في نافذة منخفضة الضغط مع `FILLFACTOR = 90` |

---

## 3. تحديث الإحصاءات (`UPDATE STATISTICS`)
- بعد `REORGANIZE` (التي لا تحدّث الإحصاءات تلقائياً) نفّذ:
  ```sql
  UPDATE STATISTICS dbo.artworks WITH SAMPLE 50 PERCENT;
  UPDATE STATISTICS dbo.contact_channels WITH FULLSCAN;
  ```
- بعد `REBUILD` تتحدّث الإحصاءات تلقائياً (`FULLSCAN`).
- راجع بعد الصيانة [execution-plan-check.sql](file:///d:/MyProject/Artlink/database/diagnostics/execution-plan-check.sql) للتأكد من استمرار `Index Seek` و`0 Key Lookups` على جميع الفهارس السبعة (`IX_artworks_covering_*`، `IX_categories_covering_active_sort`، `IX_designers_covering_active_join`، و`IX_contact_channels_covering_designer`).
