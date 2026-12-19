<?php

declare(strict_types=1);

namespace App\Modules\Media\Models;

final readonly class MediaAsset
{
    /**
     * @param array<int, string> $variants Map of pixel width => relative/CDN URL
     */
    public function __construct(
        public string $path,
        public string $thumbnailPath,
        public string $mime,
        public int $size,
        public int $width,
        public int $height,
        public bool $compressed,
        public array $variants = [],
        public string $srcset = '',
        public string $sizes = '',
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'cover_image'     => $this->path,
            'thumbnail_image' => $this->thumbnailPath,
            'srcset'          => $this->srcset,
            'sizes'           => $this->sizes,
            'variants'        => $this->variants,
            'mime'            => $this->mime,
            'size'            => $this->size,
            'width'           => $this->width,
            'height'          => $this->height,
            'compressed'      => $this->compressed,
        ];
    }
}
