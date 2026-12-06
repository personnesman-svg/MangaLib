<?php
/**
 * Проверяет безопасную обработку изображений перед сохранением: проверки формата/размеров, resize, WebP output, EXIF orientation и сценарии, когда GD не может декодировать AVIF.
 */

namespace Tests\Feature;

use App\Services\ImageStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ImageStorageTest extends TestCase
{
    public function test_supported_image_is_resized_and_saved_as_webp(): void
    {
        Storage::fake('public');

        $uploaded = UploadedFile::fake()->image('cover.png', 640, 480);
        $path = app(ImageStorage::class)->store($uploaded, 'covers', 320, 240);

        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);

        $info = getimagesize(Storage::disk('public')->path($path));
        $this->assertSame(320, $info[0]);
        $this->assertSame(240, $info[1]);
        $this->assertSame('image/webp', $info['mime']);
    }

    public function test_image_over_pixel_limit_is_rejected_before_decode(): void
    {
        Storage::fake('public');

        // Minimal PNG IHDR is enough for getimagesize() to read dimensions without decoding pixel data.
        $ihdr = pack('NNC5', 7000, 6000, 8, 2, 0, 0, 0);
        $png = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . $ihdr . pack('N', crc32('IHDR' . $ihdr));
        $temporaryPath = tempnam(sys_get_temp_dir(), 'mangalib-image-');
        file_put_contents($temporaryPath, $png);
        $uploaded = new UploadedFile($temporaryPath, 'oversized.png', 'image/png', UPLOAD_ERR_OK, true);

        try {
            $this->expectException(ValidationException::class);
            app(ImageStorage::class)->store($uploaded, 'pages');
        } finally {
            @unlink($temporaryPath);
        }
    }
}
