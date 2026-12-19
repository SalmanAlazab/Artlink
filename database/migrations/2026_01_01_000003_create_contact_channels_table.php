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
        Schema::create('contact_channels', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('designer_id')->constrained('designers')->cascadeOnDelete();
            $table->string('channel_type', 16); // 'whatsapp' | 'email'
            $table->string('channel_value', 254);
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['designer_id', 'channel_type', 'channel_value'], 'uq_contact_channels_designer_type_val');
            $table->index(['designer_id', 'is_active', 'is_primary', 'id'], 'ix_contact_channels_designer_active');
        });

        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement(
                "ALTER TABLE dbo.contact_channels ADD CONSTRAINT CK_contact_channels_type CHECK (channel_type IN ('whatsapp', 'email'))",
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_channels');
    }
};
