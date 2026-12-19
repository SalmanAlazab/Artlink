<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Category extends Model
{
    protected $table = 'categories';

    protected $fillable = [
        'slug',
        'name_ar',
        'name_en',
        'description_ar',
        'description_en',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active'  => 'boolean',
        ];
    }

    /**
     * @param Builder<Category> $query
     * @return Builder<Category>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** @return HasMany<Artwork, $this> */
    public function artworks(): HasMany
    {
        return $this->hasMany(Artwork::class, 'category_id');
    }

    public function localizedName(string $locale): string
    {
        return $locale === 'en'
            ? ($this->name_en !== '' ? $this->name_en : $this->name_ar)
            : ($this->name_ar !== '' ? $this->name_ar : $this->name_en);
    }

    public function localizedDescription(string $locale): ?string
    {
        return $locale === 'en'
            ? (($this->description_en !== null && $this->description_en !== '') ? $this->description_en : $this->description_ar)
            : (($this->description_ar !== null && $this->description_ar !== '') ? $this->description_ar : $this->description_en);
    }

    /** @return array<string, mixed> */
    public function toLocalizedArray(string $locale): array
    {
        return [
            'id'          => (int) $this->id,
            'slug'        => (string) $this->slug,
            'name'        => $this->localizedName($locale),
            'description' => $this->localizedDescription($locale),
        ];
    }
}
