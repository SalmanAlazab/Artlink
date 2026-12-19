<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', static function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name_ar', 120);
            $table->string('name_en', 120);
            $table->string('description_ar', 400)->nullable();
            $table->string('description_en', 400)->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order', 'id'], 'ix_categories_active_sort');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
