<?php

declare(strict_types=1);

namespace App\Modules\Catalog\DTO;

/**
 * Lightweight immutable DTO built directly from stdClass Query Builder rows
 * to avoid heavy Eloquent model & relation hydration on high-traffic public listings.
 */
final readonly class ArtworkCardDto
{
    /**
     * @param list<object{channel_type: string, channel_value: string, is_primary: bool|int}> $contactChannels
     */
    public function __construct(
        public int $id,
        public int $designerId,
        public int $categoryId,
        public string $slug,
        public string $titleAr,
        public string $titleEn,
        public ?string $summaryAr,
        public ?string $summaryEn,
        public string $coverImagePath,
        public bool $isFeatured,
        public string $createdAt,
        public string $categorySlug,
        public string $categoryNameAr,
        public string $categoryNameEn,
        public string $designerSlug,
        public string $designerNameAr,
        public string $designerNameEn,
        public ?string $designerAvatarPath,
        public bool $designerIsVerified,
        public array $contactChannels = [],
    ) {
    }

    /**
     * @param list<object{channel_type: string, channel_value: string, is_primary: bool|int}> $channels
     */
    public static function fromStdClass(object $row, array $channels = []): self
    {
        return new self(
            id: (int) $row->id,
            designerId: (int) $row->designer_id,
            categoryId: (int) $row->category_id,
            slug: (string) $row->slug,
            titleAr: (string) $row->title_ar,
            titleEn: (string) $row->title_en,
            summaryAr: isset($row->summary_ar) ? (string) $row->summary_ar : null,
            summaryEn: isset($row->summary_en) ? (string) $row->summary_en : null,
            coverImagePath: (string) $row->cover_image_path,
            isFeatured: !empty($row->is_featured),
            createdAt: (string) $row->created_at,
            categorySlug: (string) $row->category_slug,
            categoryNameAr: (string) $row->category_name_ar,
            categoryNameEn: (string) $row->category_name_en,
            designerSlug: (string) $row->designer_slug,
            designerNameAr: (string) $row->designer_name_ar,
            designerNameEn: (string) $row->designer_name_en,
            designerAvatarPath: isset($row->designer_avatar_path) ? (string) $row->designer_avatar_path : null,
            designerIsVerified: !empty($row->designer_is_verified),
            contactChannels: $channels,
        );
    }

    public function title(string $locale): string
    {
        return $locale === 'en'
            ? ($this->titleEn !== '' ? $this->titleEn : $this->titleAr)
            : ($this->titleAr !== '' ? $this->titleAr : $this->titleEn);
    }

    public function summary(string $locale): ?string
    {
        return $locale === 'en'
            ? (($this->summaryEn !== null && $this->summaryEn !== '') ? $this->summaryEn : $this->summaryAr)
            : (($this->summaryAr !== null && $this->summaryAr !== '') ? $this->summaryAr : $this->summaryEn);
    }

    public function categoryName(string $locale): string
    {
        return $locale === 'en'
            ? ($this->categoryNameEn !== '' ? $this->categoryNameEn : $this->categoryNameAr)
            : ($this->categoryNameAr !== '' ? $this->categoryNameAr : $this->categoryNameEn);
    }

    public function designerName(string $locale): string
    {
        return $locale === 'en'
            ? ($this->designerNameEn !== '' ? $this->designerNameEn : $this->designerNameAr)
            : ($this->designerNameAr !== '' ? $this->designerNameAr : $this->designerNameEn);
    }
}
