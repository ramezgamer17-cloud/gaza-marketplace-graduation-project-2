<?php

namespace App\Filament\Forms;

use App\Services\MediaOptimizationService;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Utilities\Get;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class MediaUpload extends FileUpload
{
    public function storeCover(): static
    {
        [$width, $height] = config('media.image.max_dimensions.store_cover');

        return $this->image()
            ->imageEditor()
            ->automaticallyResizeImagesMode('contain')
            ->automaticallyResizeImagesToWidth((string) $width)
            ->automaticallyResizeImagesToHeight((string) $height)
            ->automaticallyUpscaleImagesWhenResizing(false)
            ->helperText('يُقصّ الغلاف تلقائيًا بنسبة ٣ إلى ١. اضغط على القلم لتحديد الجزء الظاهر قبل الحفظ.');
    }

    public function getAutomaticallyCropImagesAspectRatio(): ?string
    {
        // Tell FilePond to crop before uploading. imageAspectRatio() would also
        // reject originals with a different ratio before the server can crop.
        if ($this->getName() === 'cover') {
            return '3:1';
        }

        return parent::getAutomaticallyCropImagesAspectRatio();
    }

    public function storyImages(): static
    {
        [$width, $height] = config('media.image.max_dimensions.story');
        $isImage = fn (Get $get): bool => $get('media_type') !== 'video';

        return $this->imageEditor($isImage)
            ->imageEditorAspectRatioOptions([null, '9:16', '1:1', '16:9'])
            ->automaticallyResizeImagesMode('contain')
            ->automaticallyResizeImagesToWidth(fn (Get $get) => $isImage($get) ? (string) $width : null)
            ->automaticallyResizeImagesToHeight(fn (Get $get) => $isImage($get) ? (string) $height : null)
            ->automaticallyUpscaleImagesWhenResizing(false);
    }

    public function saveUploadedFile(TemporaryUploadedFile $file): ?string
    {
        if ($this->getName() === 'media_path' && str_starts_with($file->getMimeType(), 'video/')) {
            return parent::saveUploadedFile($file);
        }

        $preset = match ($this->getName()) {
            'logo' => 'logo',
            'cover' => 'store_cover',
            'hero_image' => 'cover',
            'thumbnail', 'images' => 'product',
            'media_path' => 'story',
            default => 'default',
        };

        return app(MediaOptimizationService::class)->storeOptimizedBytes(
            $file->get(), $this->getDirectory(), $preset, $this->getDiskName(), $this->getStatePath()
        );
    }
}
