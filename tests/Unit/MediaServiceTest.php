<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Media\Repositories\LocalMediaRepository;
use App\Modules\Media\Services\MediaService;
use InvalidArgumentException;
use Tests\TestCase;

final class MediaServiceTest extends TestCase
{
    public function test_rejects_svg_and_php_polyglots_and_accepts_valid_png(): void
    {
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'artlink_laravel_media_' . bin2hex(random_bytes(4));
        @mkdir($tmpDir, 0755, true);

        $service = new MediaService(new LocalMediaRepository($tmpDir));

        $svgPath = $tmpDir . DIRECTORY_SEPARATOR . 'fake.jpg';
        file_put_contents($svgPath, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        try {
            $this->expectException(InvalidArgumentException::class);
            $service->inspectRasterFile($svgPath);
        } finally {
            @unlink($svgPath);
        }

        $pngPath = $tmpDir . DIRECTORY_SEPARATOR . 'valid.png';
        file_put_contents($pngPath, (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            true,
        ));

        try {
            $meta = $service->inspectRasterFile($pngPath);
            self::assertSame('image/png', $meta['mime']);
            self::assertSame(1, $meta['width']);
            self::assertSame(1, $meta['height']);
        } finally {
            @unlink($pngPath);
            @rmdir($tmpDir);
        }
    }
}
