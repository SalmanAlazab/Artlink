<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Designers\Models\Designer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Artwork extends Model
{
    protected $table = 'artworks';

    protected $fillable = [
        'designer_id',
        'category_id',
        'slug',
        'title_ar',
        'title_en',
        'summary_ar',
        'summary_en',
        'description_ar',
        'description_en',
        'cover_image_path',
        'is_published',
        'is_featured',
    ];

    protected function casts(): array
    {
        return [
            'designer_id'  => 'integer',
            'category_id'  => 'integer',
            'is_published' => 'boolean',
            'is_featured'  => 'boolean',
        ];
    }

    /**
     * @param Builder<Artwork> $query
     * @return Builder<Artwork>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /**
     * Reusable scope projecting only lean gallery columns (excludes NVARCHAR(MAX) descriptions).
     *
     * @param Builder<Artwork> $query
     * @return Builder<Artwork>
     */
    public function scopeForGalleryListing(Builder $query): Builder
    {
        return $query->published()->select([
            'id',
            'designer_id',
            'category_id',
            'slug',
            'title_ar',
            'title_en',
            'summary_ar',
            'summary_en',
            'cover_image_path',
            'is_published',
            'is_featured',
            'created_at',
        ]);
    }

    /**
     * Reusable scope applying whitelisted sort order aligned with SQL Server covering indexes.
     *
     * @param Builder<Artwork> $query
     * @return Builder<Artwork>
     */
    public function scopeApplySort(Builder $query, string $sort): Builder
    {
        if ($sort === 'featured') {
            return $query->orderByDesc('is_featured')->orderByDesc('created_at')->orderByDesc('id');
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    /** @return BelongsTo<Designer, $this> */
    public function designer(): BelongsTo
    {
        return $this->belongsTo(Designer::class, 'designer_id');
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function localizedTitle(string $locale): string
    {
        return $locale === 'en'
            ? ($this->title_en !== '' ? $this->title_en : $this->title_ar)
            : ($this->title_ar !== '' ? $this->title_ar : $this->title_en);
    }

    public function localizedSummary(string $locale): ?string
    {
        return $locale === 'en'
            ? (($this->summary_en !== null && $this->summary_en !== '') ? $this->summary_en : $this->summary_ar)
            : (($this->summary_ar !== null && $this->summary_ar !== '') ? $this->summary_ar : $this->summary_en);
    }

    public function localizedDescription(string $locale): ?string
    {
        return $locale === 'en'
            ? (($this->description_en !== null && $this->description_en !== '') ? $this->description_en : $this->description_ar)
            : (($this->description_ar !== null && $this->description_ar !== '') ? $this->description_ar : $this->description_en);
    }
}
