<?php

namespace App\Filament\Forms;

use App\Services\MediaOptimizationService;
use Filament\Forms\Components\FileUpload;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class MediaUpload extends FileUpload
{
    public function saveUploadedFile(TemporaryUploadedFile $file): ?string
    {
        if ($this->getName() === 'media_path' && str_starts_with($file->getMimeType(), 'video/')) {
            return parent::saveUploadedFile($file);
        }

        $preset = match ($this->getName()) {
            'logo' => 'logo',
            'cover', 'hero_image' => 'cover',
            'thumbnail', 'images' => 'product',
            'media_path' => 'story',
            default => 'default',
        };

        return app(MediaOptimizationService::class)->storeOptimizedBytes(
            $file->get(), $this->getDirectory(), $preset, $this->getDiskName(), $this->getStatePath()
        );
    }
}
