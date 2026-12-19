<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_clicks', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('designer_id')->constrained('designers');
            $table->foreignId('artwork_id')->nullable()->constrained('artworks');
            $table->string('channel_type', 16); // 'whatsapp' | 'email'
            $table->char('locale', 2);          // 'ar' | 'en'
            $table->char('ip_hash', 64);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['designer_id', 'created_at'], 'ix_contact_clicks_designer_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_clicks');
    }
};
