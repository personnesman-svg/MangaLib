<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Проверяет размеры загружаемых изображений, нормализует их в WebP и удаляет метаданные.
 * AVIF сохраняется в исходном виде только если текущая сборка GD не умеет его декодировать.
 */
class ImageStorage
{
    private const MAX_SIDE = 12000;
    private const MAX_PIXELS = 40000000;
    private const WEBP_QUALITY = 88;

    /**
     * Сохраняет изображение на public-диск. Для обложек передаются меньшие пределы, чем для страниц.
     */
    public function store(
        UploadedFile $file,
        string $directory,
        int $maxWidth = 3200,
        int $maxHeight = 5000,
    ): string {
        $info = @getimagesize($file->getRealPath());
        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);
        $mime = (string) ($info['mime'] ?? '');

        if (
            !$info
            || $width < 1
            || $height < 1
            || $width > self::MAX_SIDE
            || $height > self::MAX_SIDE
            || ($width * $height) > self::MAX_PIXELS
        ) {
            throw ValidationException::withMessages([
                'image' => ['Изображение слишком большое по разрешению. Максимум — 12 000 px по стороне и 40 мегапикселей.'],
            ]);
        }

        // Для распространённых форматов GD читает файл напрямую с диска: так не создаётся лишняя PHP-копия сжатого файла в памяти.
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($file->getRealPath()),
            'image/png' => @imagecreatefrompng($file->getRealPath()),
            'image/webp' => function_exists('imagecreatefromwebp')
                ? @imagecreatefromwebp($file->getRealPath())
                : false,
            default => false,
        };

        // Резервный декодер нужен для AVIF и нестандартных сборок GD; для обычных JPG/PNG/WebP он не запускается.
        if (!$image instanceof \\GdImage) {
            $bytes = @file_get_contents($file->getRealPath());
            $image = is_string($bytes) ? @imagecreatefromstring($bytes) : false;
        }

        // AVIF остаётся доступен даже в сборках GD без AVIF-декодера; размер уже проверен выше.
        if (!$image instanceof \GdImage) {
            if ($mime === 'image/avif') {
                return $this->storeOriginal($file, $directory);
            }

            throw ValidationException::withMessages([
                'image' => ['Не удалось прочитать изображение. Сохрани его как JPG, PNG или WebP и повтори загрузку.'],
            ]);
        }

        try {
            // Ориентируем пиксели до resize/encode: после WebP-конвертации исходные EXIF уже не используются браузером.
            $image = $this->applyExifOrientation($image, $file, $mime);
            $sourceWidth = imagesx($image);
            $sourceHeight = imagesy($image);
            // Scale никогда не превышает 1: маленькие картинки не растягиваются, большие вписываются в обе стороны.
            $scale = min(1, $maxWidth / $sourceWidth, $maxHeight / $sourceHeight);

            if ($scale < 1) {
                $targetWidth = max(1, (int) floor($sourceWidth * $scale));
                $targetHeight = max(1, (int) floor($sourceHeight * $scale));
                $resized = imagecreatetruecolor($targetWidth, $targetHeight);

                if (!$resized instanceof \GdImage) {
                    throw new \RuntimeException('Не удалось подготовить изображение для уменьшения.');
                }

                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
                imagefilledrectangle($resized, 0, 0, $targetWidth, $targetHeight, $transparent);

                if (!imagecopyresampled(
                    $resized,
                    $image,
                    0,
                    0,
                    0,
                    0,
                    $targetWidth,
                    $targetHeight,
                    $sourceWidth,
                    $sourceHeight,
                )) {
                    imagedestroy($resized);
                    throw new \RuntimeException('Не удалось уменьшить изображение.');
                }

                imagedestroy($image);
                $image = $resized;
            }

            if (!function_exists('imagewebp')) {
                throw new \RuntimeException('GD собран без поддержки WebP.');
            }

            // Кодируем в памяти, чтобы сохранить результат в Storage под UUID-именем без исходных EXIF metadata.
            ob_start();
            $encoded = imagewebp($image, null, self::WEBP_QUALITY);
            $webp = ob_get_clean();

            if (!$encoded || !is_string($webp) || $webp === '') {
                throw new \RuntimeException('Не удалось преобразовать изображение в WebP.');
            }

            $path = trim($directory, '/') . '/' . Str::uuid() . '.webp';
            if (!Storage::disk('public')->put($path, $webp)) {
                throw new \RuntimeException('Не удалось сохранить обработанное изображение.');
            }

            return $path;
        } finally {
            if ($image instanceof \GdImage) {
                imagedestroy($image);
            }
        }
    }

    /**
     * Корректирует ориентацию JPEG по EXIF до перекодирования, чтобы изображение не оказалось повёрнуто.
     */
    private function applyExifOrientation(\GdImage $image, UploadedFile $file, string $mime): \GdImage
    {
        if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
            return $image;
        }

        $metadata = @exif_read_data($file->getRealPath(), 'IFD0', true);
        $orientation = (int) ($metadata['IFD0']['Orientation'] ?? $metadata['Orientation'] ?? 1);

        $flip = match ($orientation) {
            2, 5, 7 => IMG_FLIP_HORIZONTAL,
            4 => IMG_FLIP_VERTICAL,
            default => null,
        };

        if ($flip !== null) {
            imageflip($image, $flip);
        }

        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => 270,
            default => 0,
        };

        if ($angle !== 0) {
            $background = imagecolorallocatealpha($image, 0, 0, 0, 127);
            $rotated = imagerotate($image, $angle, $background);
            if (!$rotated instanceof \GdImage) {
                throw new \RuntimeException('Не удалось исправить ориентацию изображения.');
            }
            imagedestroy($image);
            return $rotated;
        }

        return $image;
    }

    /**
     * Сохраняет проверенный AVIF без перекодирования, если GD не поддерживает его декодирование.
     */
    private function storeOriginal(UploadedFile $file, string $directory): string
    {
        $path = $file->store($directory, 'public');
        if (!$path) {
            throw new \RuntimeException('Не удалось сохранить изображение.');
        }

        return $path;
    }
}
