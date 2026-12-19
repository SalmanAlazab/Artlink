<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_click_daily_rollups', static function (Blueprint $table): void {
            $table->id();
            $table->date('metric_date');
            $table->foreignId('designer_id')->constrained('designers');
            $table->unsignedBigInteger('artwork_id')->default(0); // 0 = designer profile click (non-null for SQL Server UNIQUE index)
            $table->string('channel_type', 16); // 'whatsapp' | 'email'
            $table->char('locale', 2);          // 'ar' | 'en'
            $table->unsignedBigInteger('clicks_count')->default(0);
            $table->timestamps();

            $table->unique(
                ['metric_date', 'designer_id', 'artwork_id', 'channel_type', 'locale'],
                'uq_click_rollups_dimension',
            );
            $table->index(['designer_id', 'metric_date'], 'ix_click_rollups_designer_date');
            $table->index(['metric_date', 'channel_type'], 'ix_click_rollups_date_channel');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_click_daily_rollups');
    }
};
