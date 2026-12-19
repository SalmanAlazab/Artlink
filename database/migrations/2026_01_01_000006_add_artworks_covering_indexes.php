<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlsrv') {
            return;
        }

        // 1. Global latest published gallery (zero Key Lookups via INCLUDE)
        DB::statement(<<<'SQL'
            IF NOT EXISTS (
                SELECT 1 FROM sys.indexes
                WHERE name = N'IX_artworks_covering_global_latest'
                  AND object_id = OBJECT_ID(N'dbo.artworks')
            )
            BEGIN
                CREATE NONCLUSTERED INDEX IX_artworks_covering_global_latest
                    ON dbo.artworks (is_published, created_at DESC, id DESC)
                    INCLUDE (designer_id, category_id, slug, title_ar, title_en, summary_ar, summary_en, cover_image_path, is_featured)
                    WHERE is_published = 1;
            END
        SQL);

        // 2. Category + Featured sorting (zero Key Lookups via INCLUDE)
        DB::statement(<<<'SQL'
            IF NOT EXISTS (
                SELECT 1 FROM sys.indexes
                WHERE name = N'IX_artworks_covering_category_featured'
                  AND object_id = OBJECT_ID(N'dbo.artworks')
            )
            BEGIN
                CREATE NONCLUSTERED INDEX IX_artworks_covering_category_featured
                    ON dbo.artworks (is_published, category_id, is_featured DESC, created_at DESC, id DESC)
                    INCLUDE (designer_id, slug, title_ar, title_en, summary_ar, summary_en, cover_image_path)
                    WHERE is_published = 1;
            END
        SQL);

        // 3. Narrow covering index for bilingual title/summary search queries
        DB::statement(<<<'SQL'
            IF NOT EXISTS (
                SELECT 1 FROM sys.indexes
                WHERE name = N'IX_artworks_covering_search_titles'
                  AND object_id = OBJECT_ID(N'dbo.artworks')
            )
            BEGIN
                CREATE NONCLUSTERED INDEX IX_artworks_covering_search_titles
                    ON dbo.artworks (is_published, title_ar, title_en)
                    INCLUDE (id, designer_id, category_id, slug, summary_ar, summary_en, cover_image_path, is_featured, created_at)
                    WHERE is_published = 1;
            END
        SQL);

        // 4. Covering filtered index on contact_channels for eager-loaded designer WhatsApp/Email links
        DB::statement(<<<'SQL'
            IF NOT EXISTS (
                SELECT 1 FROM sys.indexes
                WHERE name = N'IX_contact_channels_covering_designer'
                  AND object_id = OBJECT_ID(N'dbo.contact_channels')
            )
            BEGIN
                CREATE NONCLUSTERED INDEX IX_contact_channels_covering_designer
                    ON dbo.contact_channels (designer_id, is_active, is_primary DESC, id ASC)
                    INCLUDE (channel_type, channel_value)
                    WHERE is_active = 1;
            END
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlsrv') {
            return;
        }

        $drops = [
            ['dbo.artworks', 'IX_artworks_covering_global_latest'],
            ['dbo.artworks', 'IX_artworks_covering_category_featured'],
            ['dbo.artworks', 'IX_artworks_covering_search_titles'],
            ['dbo.contact_channels', 'IX_contact_channels_covering_designer'],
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
