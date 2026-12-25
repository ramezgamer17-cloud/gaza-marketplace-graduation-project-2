<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
        $field = match ($directory) {
            'avatars' => 'avatar',
            'covers' => 'cover',
            'verification-docs' => 'identity_document',
            default => 'attachment',
        };

        return $this->storeOptimizedBytes($file->get(), $directory, $preset, $disk, $field);
    }

    public function storeOptimizedBytes(
        string $bytes,
        string $directory,
        string $preset = 'default',
        ?string $disk = null,
        string $field = 'image'
    ): string {
        $storage = Storage::disk($disk ?? $this->disk());
        if ($this->exceedsDecodeLimit($bytes)) {
            throw ValidationException::withMessages([$field => 'أبعاد الصورة كبيرة جدًا للمعالجة. صغّر الصورة ثم حاول مجددًا.']);
        }
        $webp = $this->encodeWebp($bytes, $preset);
        if ($webp === null || ! $this->isWebp($webp)) {
            throw ValidationException::withMessages([$field => 'تعذّر تحويل الصورة إلى WebP. جرّب صورة أخرى.']);
        }

        $path = ltrim(trim($directory, '/').'/'.Str::random(32).'.webp', '/');
        if (! $storage->put($path, $webp)) {
            throw ValidationException::withMessages([$field => 'تعذّر تخزين الصورة. حاول مرة أخرى.']);
        }

        return $path;
    }

    private function isWebp(string $bytes): bool
    {
        return (@getimagesizefromstring($bytes)[2] ?? null) === IMAGETYPE_WEBP;
    }

    private function exceedsDecodeLimit(string $bytes): bool
    {
        $size = @getimagesizefromstring($bytes);
        if (! $size) {
            return false;
        }

        [$width, $height] = $size;

        return $width < 1 || $height < 1
            || $width > (int) config('media.image.max_decode_dimension', 8192)
            || $height > (int) config('media.image.max_decode_dimension', 8192)
            || $width * $height > (int) config('media.image.max_decode_pixels', 4000000);
    }

    public function convertStoredImageToWebp(
        ?string $path,
        string $preset = 'default',
        ?string $disk = null
    ): ?string {
        $storage = Storage::disk($disk ?? $this->disk());
        if (blank($path) || str_ends_with(strtolower($path), '.webp') || ! $storage->exists($path)) {
            return $path;
        }

        $newPath = $this->storeOptimizedBytes($storage->get($path), dirname($path), $preset, $disk);
        $storage->delete($path);

        return $newPath;
    }

    /**
     * معالجة وتصغير الصورة وتحويلها إلى بايتات WebP.
     */
    public function encodeWebp(string $bytes, string $preset = 'default'): ?string
    {
        if (strlen($bytes) < 24 || ! @getimagesizefromstring($bytes) || $this->exceedsDecodeLimit($bytes)) {
            return null;
        }

        try {
            $manager = new ImageManager(new GdDriver);
            $image = $manager->read($bytes);

            [$maxW, $maxH] = config("media.image.max_dimensions.{$preset}")
                ?? config('media.image.max_dimensions.default', [1400, 1400]);

            if ($preset === 'store_cover') {
                $image->coverDown($maxW, $maxH);
            } else {
                $image->scaleDown(width: $maxW, height: $maxH);
            }
            $quality = (int) config('media.image.quality', 82);

            // Keep documents legible. Bound costly retries on detailed photographs.
            if ($preset === 'document') {
                return (string) $image->toWebp($quality);
            }
            $story = $preset === 'story';
            $encoded = (string) $image->toWebp(min($quality, $story ? 68 : 75));
            if (strlen($encoded) > ($story ? 245760 : 327680)) {
                $image->scaleDown(width: $story ? 720 : 1000, height: $story ? 1280 : 1000);
                $encoded = (string) $image->toWebp(min($quality, 64));
            }

            return $encoded;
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
