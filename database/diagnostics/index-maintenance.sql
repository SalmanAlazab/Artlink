-- ============================================================================
-- Artlink SQL Server Index Size, Fragmentation & Maintenance Diagnostic Script
-- Generates actionable REORGANIZE (5%-30%) vs REBUILD (>30%) commands.
-- ============================================================================
USE [ArtlinkDB];
GO

SELECT
    OBJECT_SCHEMA_NAME(ips.object_id) + '.' + OBJECT_NAME(ips.object_id) AS table_name,
    i.name                                                               AS index_name,
    i.type_desc                                                          AS index_type,
    ips.page_count,
    CAST(SUM(au.total_pages) * 8.0 / 1024.0 AS DECIMAL(10, 2))          AS size_mb,
    CAST(ips.avg_fragmentation_in_percent AS DECIMAL(5, 2))              AS fragmentation_pct,
    CASE
        WHEN ips.page_count < 1000 THEN 'SKIP (< 1000 pages)'
        WHEN ips.avg_fragmentation_in_percent >= 30.0 THEN 'REBUILD'
        WHEN ips.avg_fragmentation_in_percent >= 5.0  THEN 'REORGANIZE'
        ELSE 'HEALTHY'
    END AS recommended_action,
    CASE
        WHEN ips.page_count < 1000 THEN NULL
        WHEN ips.avg_fragmentation_in_percent >= 30.0 THEN
            N'ALTER INDEX ' + QUOTENAME(i.name) + N' ON ' + QUOTENAME(OBJECT_SCHEMA_NAME(ips.object_id)) + N'.' + QUOTENAME(OBJECT_NAME(ips.object_id)) + N' REBUILD WITH (FILLFACTOR = 90, SORT_IN_TEMPDB = ON);'
        WHEN ips.avg_fragmentation_in_percent >= 5.0 THEN
            N'ALTER INDEX ' + QUOTENAME(i.name) + N' ON ' + QUOTENAME(OBJECT_SCHEMA_NAME(ips.object_id)) + N'.' + QUOTENAME(OBJECT_NAME(ips.object_id)) + N' REORGANIZE;'
        ELSE NULL
    END AS maintenance_sql
FROM sys.dm_db_index_physical_stats(DB_ID(), NULL, NULL, NULL, 'LIMITED') AS ips
INNER JOIN sys.indexes AS i
    ON i.object_id = ips.object_id AND i.index_id = ips.index_id
INNER JOIN sys.partitions AS p
    ON p.object_id = i.object_id AND p.index_id = i.index_id
INNER JOIN sys.allocation_units AS au
    ON au.container_id = p.partition_id
WHERE i.name IS NOT NULL
  AND OBJECT_NAME(ips.object_id) IN ('artworks', 'categories', 'designers', 'contact_channels', 'contact_clicks')
GROUP BY
    ips.object_id, i.name, i.type_desc, ips.page_count, ips.avg_fragmentation_in_percent
ORDER BY
    ips.avg_fragmentation_in_percent DESC, size_mb DESC;
GO
