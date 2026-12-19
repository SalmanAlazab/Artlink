<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artworks', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('designer_id')->constrained('designers');
            $table->foreignId('category_id')->constrained('categories');
            $table->string('slug', 160)->unique();
            $table->string('title_ar', 200);
            $table->string('title_en', 200);
            $table->string('summary_ar', 500)->nullable();
            $table->string('summary_en', 500)->nullable();
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->string('cover_image_path', 300);
            $table->boolean('is_published')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->timestamps();

            // Portable composite indexes for pagination, category filtering, sorting, and designer portfolio
            $table->index(['is_published', 'category_id', 'created_at', 'id'], 'ix_artworks_pub_cat_created');
            $table->index(['is_published', 'created_at', 'id'], 'ix_artworks_pub_created');
            $table->index(['is_published', 'is_featured', 'created_at', 'id'], 'ix_artworks_pub_feat_created');
            $table->index(['designer_id', 'is_published', 'created_at', 'id'], 'ix_artworks_designer_pub_created');
        });

        // SQL Server filtered covering indexes eliminate Key Lookups on published gallery queries
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement(<<<'SQL'
                CREATE NONCLUSTERED INDEX IX_artworks_sqlsrv_covering_cat
                    ON dbo.artworks (is_published, category_id, created_at DESC, id DESC)
                    INCLUDE (designer_id, slug, title_ar, title_en, summary_ar, summary_en, cover_image_path, is_featured)
                    WHERE is_published = 1
            SQL);

            DB::statement(<<<'SQL'
                CREATE NONCLUSTERED INDEX IX_artworks_sqlsrv_covering_featured
                    ON dbo.artworks (is_published, is_featured DESC, created_at DESC, id DESC)
                    INCLUDE (designer_id, category_id, slug, title_ar, title_en, summary_ar, summary_en, cover_image_path)
                    WHERE is_published = 1
            SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('artworks');
    }
};
