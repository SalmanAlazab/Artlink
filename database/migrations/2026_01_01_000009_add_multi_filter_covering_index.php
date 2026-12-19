<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds a filtered covering composite index for multi-filter queries (category_id + designer_id + is_published)
 * ordered by (created_at DESC, id DESC) to avoid expensive Sort and Key Lookup operators in SQL Server.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlsrv') {
            return;
        }

        DB::statement(<<<'SQL'
            IF NOT EXISTS (
                SELECT 1 FROM sys.indexes
                WHERE name = N'IX_artworks_covering_cat_designer_created'
                  AND object_id = OBJECT_ID(N'dbo.artworks')
            )
            BEGIN
                CREATE NONCLUSTERED INDEX IX_artworks_covering_cat_designer_created
                    ON dbo.artworks (is_published, category_id, designer_id, created_at DESC, id DESC)
                    INCLUDE (slug, title_ar, title_en, summary_ar, summary_en, cover_image_path, is_featured)
                    WHERE is_published = 1;
            END
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlsrv') {
            return;
        }

        DB::statement(<<<'SQL'
            IF EXISTS (
                SELECT 1 FROM sys.indexes
                WHERE name = N'IX_artworks_covering_cat_designer_created'
                  AND object_id = OBJECT_ID(N'dbo.artworks')
            )
            DROP INDEX [IX_artworks_covering_cat_designer_created] ON dbo.artworks;
        SQL);
    }
};
