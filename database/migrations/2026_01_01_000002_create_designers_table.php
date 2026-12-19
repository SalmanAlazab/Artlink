<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('designers', static function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('display_name_ar', 150);
            $table->string('display_name_en', 150);
            $table->string('specialty_ar', 160)->nullable();
            $table->string('specialty_en', 160)->nullable();
            $table->string('bio_ar', 1200)->nullable();
            $table->string('bio_en', 1200)->nullable();
            $table->string('city_ar', 80)->nullable();
            $table->string('city_en', 80)->nullable();
            $table->string('avatar_path', 300)->nullable();
            $table->boolean('is_verified')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'slug'], 'ix_designers_active_slug');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('designers');
    }
};
