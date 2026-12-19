-- ============================================================================
-- Artlink SQL Server Execution Plan & Key Lookup Diagnostics
-- Run inside SSMS (Include Actual Execution Plan: Ctrl+M) or via sqlcmd.
-- ============================================================================
USE [ArtlinkDB];
GO

SET STATISTICS IO ON;
SET STATISTICS TIME ON;
GO

-- ----------------------------------------------------------------------------
-- Probe 1: Category + Featured Pagination (must Index Seek on IX_artworks_published_category_featured_created)
-- Expected: 0 Key Lookups on dbo.artworks because all projected columns are in INCLUDE().
-- ----------------------------------------------------------------------------
DECLARE @CategoryId INT = 1;
DECLARE @Offset INT = 0;
DECLARE @Limit INT = 24;

SELECT
    a.id, a.designer_id, a.category_id, a.slug,
    a.title_ar, a.title_en, a.summary_ar, a.summary_en,
    a.cover_image_path, a.is_featured, a.created_at,
    d.slug AS designer_slug, d.display_name_ar, d.display_name_en, d.avatar_path, d.is_verified,
    c.slug AS category_slug, c.name_ar, c.name_en
FROM dbo.artworks AS a
INNER JOIN dbo.designers AS d ON d.id = a.designer_id
INNER JOIN dbo.categories AS c ON c.id = a.category_id
WHERE a.is_published = 1
  AND d.is_active = 1
  AND c.is_active = 1
  AND a.category_id = @CategoryId
ORDER BY a.is_featured DESC, a.created_at DESC, a.id DESC
OFFSET @Offset ROWS FETCH NEXT @Limit ROWS ONLY;
GO

-- ----------------------------------------------------------------------------
-- Probe 2: Parameterized Bilingual Search (uses IX_artworks_published_search_titles)
-- Recommendation: Keep description_ar/description_en (NVARCHAR(MAX)) excluded from list queries
-- to avoid expensive clustered index Key Lookups. For >500k rows with leading wildcards (%term%),
-- enable SQL Server Full-Text Index on (title_ar, title_en, summary_ar, summary_en) with CONTAINS().
-- ----------------------------------------------------------------------------
DECLARE @Search NVARCHAR(100) = N'%قافلة%';

SELECT
    a.id, a.designer_id, a.category_id, a.slug,
    a.title_ar, a.title_en, a.summary_ar, a.summary_en,
    a.cover_image_path, a.is_featured, a.created_at
FROM dbo.artworks AS a
WHERE a.is_published = 1
  AND (a.title_ar LIKE @Search OR a.title_en LIKE @Search OR a.summary_ar LIKE @Search OR a.summary_en LIKE @Search)
ORDER BY a.created_at DESC, a.id DESC
OFFSET 0 ROWS FETCH NEXT 12 ROWS ONLY;
GO

SET STATISTICS IO OFF;
SET STATISTICS TIME OFF;
GO

-- ----------------------------------------------------------------------------
-- Probe 3: Detect Key Lookups & Missing Indexes from SQL Server DMVs
-- ----------------------------------------------------------------------------
SELECT
    OBJECT_NAME(i.object_id) AS table_name,
    i.name                   AS index_name,
    s.user_seeks,
    s.user_scans,
    s.user_lookups,
    CASE
        WHEN s.user_lookups > 0 AND i.type_desc = 'CLUSTERED'
            THEN 'WARNING: Key Lookups detected — verify SELECT list stays within nonclustered INCLUDE columns'
        WHEN s.user_scans > s.user_seeks AND s.user_scans > 100
            THEN 'REVIEW: High scan ratio — consider Full-Text Index for leading-wildcard search'
        ELSE 'OK'
    END AS tuning_recommendation
FROM sys.indexes AS i
LEFT JOIN sys.dm_db_index_usage_stats AS s
    ON s.object_id = i.object_id
   AND s.index_id = i.index_id
   AND s.database_id = DB_ID()
WHERE OBJECT_NAME(i.object_id) IN ('artworks', 'categories', 'designers', 'contact_channels', 'contact_clicks')
ORDER BY table_name, s.user_lookups DESC, s.user_seeks DESC;
GO
