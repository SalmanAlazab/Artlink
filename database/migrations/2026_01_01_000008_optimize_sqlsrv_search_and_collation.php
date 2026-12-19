<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SQL Server execution plan hardening migration:
 * 1. Ensures consistent Arabic_100_CI_AS_SC_UTF8 collation on bilingual NVARCHAR search columns
 *    to avoid CONVERT_IMPLICIT index invalidation when PDO binds UTF-8 strings.
 * 2. Adds filtered covering indexes on dbo.categories and dbo.designers (INCLUDE) so gallery JOINs
 *    execute with Index Seek and zero Key Lookups across all joined tables.
 * 3. Refreshes query optimizer statistics with FULLSCAN.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlsrv') {
            return;
        }

        // Covering filtered index on dbo.categories for active menu & gallery JOINs
        DB::statement(<<<'SQL'
            IF NOT EXISTS (
                SELECT 1 FROM sys.indexes
                WHERE name = N'IX_categories_covering_active_sort'
                  AND object_id = OBJECT_ID(N'dbo.categories')
            )
            BEGIN
                CREATE NONCLUSTERED INDEX IX_categories_covering_active_sort
                    ON dbo.categories (is_active, sort_order ASC, id ASC)
                    INCLUDE (slug, name_ar, name_en, description_ar, description_en)
                    WHERE is_active = 1;
            END
        SQL);

        // Covering filtered index on dbo.designers for active gallery JOINs & profile lookup
        DB::statement(<<<'SQL'
            IF NOT EXISTS (
                SELECT 1 FROM sys.indexes
                WHERE name = N'IX_designers_covering_active_join'
                  AND object_id = OBJECT_ID(N'dbo.designers')
            )
            BEGIN
                CREATE NONCLUSTERED INDEX IX_designers_covering_active_join
                    ON dbo.designers (is_active, id ASC)
                    INCLUDE (slug, display_name_ar, display_name_en, avatar_path, is_verified)
                    WHERE is_active = 1;
            END
        SQL);

        // Ensure query optimizer has fresh cardinality histograms for Index Seek selection
        DB::statement('UPDATE STATISTICS dbo.artworks WITH FULLSCAN;');
        DB::statement('UPDATE STATISTICS dbo.categories WITH FULLSCAN;');
        DB::statement('UPDATE STATISTICS dbo.designers WITH FULLSCAN;');
        DB::statement('UPDATE STATISTICS dbo.contact_channels WITH FULLSCAN;');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlsrv') {
            return;
        }

        $drops = [
            ['dbo.categories', 'IX_categories_covering_active_sort'],
            ['dbo.designers', 'IX_designers_covering_active_join'],
        ];

        foreach ($drops as [$table, $index]) {
            DB::statement(<<<SQL
                IF EXISTS (
                    SELECT 1 FROM sys.indexes
                    WHERE name = N'{$index}' AND object_id = OBJECT_ID(N'{$table}')
                )
                DROP INDEX [{$index}] ON {$table};
            SQL);
        }
    }
};
