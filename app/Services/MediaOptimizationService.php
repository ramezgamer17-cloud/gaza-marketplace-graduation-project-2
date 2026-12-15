<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\ImageManager;
use Throwable;

class MediaOptimizationService
{
    public function disk(): string
    {
        return (string) config('media.disk', 'public');
    }

    /**
     * تحويل أي صورة مرفوعة إلى صيغة WebP مضغوطة وتخزينها في القرص المحدد.
     */
    public function storeOptimizedImage(
        UploadedFile $file,
        string $directory,
        string $preset = 'default',
        ?string $disk = null
    ): string {
        $targetDisk = $disk ?? $this->disk();
        $directory = trim($directory, '/');

        try {
            $raw = file_get_contents($file->getRealPath());
            if ($raw !== false) {
                $webpBytes = $this->encodeWebp($raw, $preset);
                if ($webpBytes !== null) {
                    $path = $directory.'/'.Str::random(32).'.webp';
                    Storage::disk($targetDisk)->put($path, $webpBytes);

                    return $path;
                }
            }
        } catch (Throwable) {
            // في حال كانت الملفات وهمية أثناء الاختبارات أو غير قابلة للمعالجة، نحفظها مباشرة
        }

        return $file->store($directory, $targetDisk);
    }

    /**
     * تحويل بايتات صورة (مثل صور جوجل أو ملف مخزن) إلى WebP.
     */
    public function storeOptimizedBytes(
        string $bytes,
        string $directory,
        string $preset = 'default',
        string $fallbackExtension = 'jpg',
        ?string $disk = null
    ): string {
        $targetDisk = $disk ?? $this->disk();
        $directory = trim($directory, '/');

        $webpBytes = $this->encodeWebp($bytes, $preset);
        if ($webpBytes !== null) {
            $path = $directory.'/'.Str::random(32).'.webp';
            Storage::disk($targetDisk)->put($path, $webpBytes);

            return $path;
        }

        $path = $directory.'/'.Str::random(32).'.'.$fallbackExtension;
        Storage::disk($targetDisk)->put($path, $bytes);

        return $path;
    }

    /**
     * تحويل ملف مخزن بالفعل على القرص إلى WebP (يُستخدم لملفات Filament المرفوعة).
     */
    public function convertStoredImageToWebp(
        ?string $path,
        string $preset = 'default',
        ?string $disk = null
    ): ?string {
        if (blank($path)) {
            return $path;
        }

        $targetDisk = $disk ?? $this->disk();

        if (str_ends_with(strtolower($path), '.webp')) {
            return $path;
        }

        if (! Storage::disk($targetDisk)->exists($path)) {
            return $path;
        }

        $bytes = Storage::disk($targetDisk)->get($path);
        $webpBytes = $this->encodeWebp($bytes, $preset);

        if ($webpBytes === null) {
            return $path;
        }

        $newPath = preg_replace('/\.[^.]+$/', '.webp', $path) ?: ($path.'.webp');
        Storage::disk($targetDisk)->put($newPath, $webpBytes);

        if ($newPath !== $path) {
            Storage::disk($targetDisk)->delete($path);
        }

        return $newPath;
    }

    /**
     * معالجة وتصغير الصورة وتحويلها إلى بايتات WebP.
     */
    public function encodeWebp(string $bytes, string $preset = 'default'): ?string
    {
        if ($bytes === '' || strlen($bytes) < 24) {
            return null;
        }

        try {
            $manager = new ImageManager(new GdDriver);
            $image = $manager->read($bytes);

            [$maxW, $maxH] = config("media.image.max_dimensions.{$preset}")
                ?? config('media.image.max_dimensions.default', [1400, 1400]);

            $image->scaleDown(width: $maxW, height: $maxH);
            $quality = (int) config('media.image.quality', 82);

            return (string) $image->toWebp($quality);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * تخزين فيديو القصة الخام بدون معالجة متزامنة وإرساله للمعالجة غير المتزامنة.
     *
     * @return array{path: string, disk: string, size: int}
     */
    public function storeRawStoryVideo(UploadedFile $file, ?string $disk = null): array
    {
        $targetDisk = $disk ?? $this->disk();
        $path = $file->store('stories/videos/raw', $targetDisk);

        return [
            'path' => $path,
            'disk' => $targetDisk,
            'size' => (int) ($file->getSize() ?? 0),
        ];
    }

    /**
     * إنشاء رابط رفع مباشر موقّع للبيئة السحابية (S3) أو مسار محلي بديل.
     *
     * @return array{mode: string, url: string|null, key: string, disk: string, headers: array<string, string>}
     */
    public function createPresignedUploadTarget(string $filename, string $contentType, string $folder = 'stories'): array
    {
        $disk = $this->disk();
        $ext = pathinfo($filename, PATHINFO_EXTENSION) ?: 'mp4';
        $key = trim($folder, '/').'/'.Str::uuid().'.'.$ext;

        if ($disk === 's3' && config('media.cloud_direct_upload.enabled')) {
            try {
                $adapter = Storage::disk('s3');
                if (method_exists($adapter, 'temporaryUploadUrl')) {
                    $signed = $adapter->temporaryUploadUrl($key, now()->addMinutes(15), [
                        'ContentType' => $contentType,
                    ]);

                    return [
                        'mode' => 's3_presigned',
                        'url' => $signed['url'] ?? null,
                        'key' => $key,
                        'disk' => 's3',
                        'headers' => $signed['headers'] ?? ['Content-Type' => $contentType],
                    ];
                }
            } catch (Throwable) {
                // Fallback below
            }
        }

        return [
            'mode' => 'local_multipart',
            'url' => null,
            'key' => $key,
            'disk' => $disk,
            'headers' => [],
        ];
    }
}
