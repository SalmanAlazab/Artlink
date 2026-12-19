<?php

declare(strict_types=1);

namespace App\Modules\Designers\Models;

use App\Modules\Catalog\Models\Artwork;
use App\Modules\Contact\Models\ContactChannel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Designer extends Model
{
    protected $table = 'designers';

    protected $fillable = [
        'slug',
        'display_name_ar',
        'display_name_en',
        'specialty_ar',
        'specialty_en',
        'bio_ar',
        'bio_en',
        'city_ar',
        'city_en',
        'avatar_path',
        'is_verified',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
            'is_active'   => 'boolean',
        ];
    }

    /**
     * @param Builder<Designer> $query
     * @return Builder<Designer>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** @return HasMany<Artwork, $this> */
    public function artworks(): HasMany
    {
        return $this->hasMany(Artwork::class, 'designer_id');
    }

    /** @return HasMany<ContactChannel, $this> */
    public function contactChannels(): HasMany
    {
        return $this->hasMany(ContactChannel::class, 'designer_id');
    }

    /** @return HasMany<ContactChannel, $this> */
    public function activeContactChannels(): HasMany
    {
        return $this->hasMany(ContactChannel::class, 'designer_id')
            ->where('is_active', true)
            ->orderByDesc('is_primary')
            ->orderBy('id');
    }

    public function localizedName(string $locale): string
    {
        return $locale === 'en'
            ? ($this->display_name_en !== '' ? $this->display_name_en : $this->display_name_ar)
            : ($this->display_name_ar !== '' ? $this->display_name_ar : $this->display_name_en);
    }

    public function localizedSpecialty(string $locale): ?string
    {
        return self::pick($locale, $this->specialty_ar, $this->specialty_en);
    }

    public function localizedBio(string $locale): ?string
    {
        return self::pick($locale, $this->bio_ar, $this->bio_en);
    }

    public function localizedCity(string $locale): ?string
    {
        return self::pick($locale, $this->city_ar, $this->city_en);
    }

    private static function pick(string $locale, ?string $ar, ?string $en): ?string
    {
        return $locale === 'en'
            ? (($en !== null && $en !== '') ? $en : $ar)
            : (($ar !== null && $ar !== '') ? $ar : $en);
    }
}
