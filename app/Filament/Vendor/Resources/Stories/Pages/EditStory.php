<?php

namespace App\Filament\Vendor\Resources\Stories\Pages;

use App\Filament\Vendor\Resources\Stories\StoryResource;
use App\Services\MediaOptimizationService;
use App\Models\Story;
use Filament\Resources\Pages\EditRecord;

class EditStory extends EditRecord
{
    protected static string $resource = StoryResource::class;

    protected function afterSave(): void
    {
        $story = $this->record;

        if ($story->media_type === Story::TYPE_IMAGE && $story->media_path) {
            $webpPath = app(MediaOptimizationService::class)->convertStoredImageToWebp(
                $story->media_path,
                $story->storage_disk ?: 'public'
            );

            if ($webpPath !== $story->media_path) {
                $story->update([
                    'media_path' => $webpPath,
                    'image' => $webpPath,
                ]);
            }
        }
    }
}
