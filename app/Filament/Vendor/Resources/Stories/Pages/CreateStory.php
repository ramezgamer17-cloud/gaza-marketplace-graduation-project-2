<?php

namespace App\Filament\Vendor\Resources\Stories\Pages;

use App\Filament\Vendor\Resources\Stories\StoryResource;
use App\Jobs\ProcessStoryVideoJob;
use App\Models\Story;
use App\Services\MediaOptimizationService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateStory extends CreateRecord
{
    protected static string $resource = StoryResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $paths = $data['media_path'] ?? [];
        if (! is_array($paths)) {
            $paths = array_filter([$paths]);
        }

        $mediaType = $data['media_type'] ?? Story::TYPE_IMAGE;
        $disk = config('media.disk', 'public');
        $expiresAt = now()->addHours((int) config('media.story.ttl_hours', 24));
        $mediaService = app(MediaOptimizationService::class);
        $lastCreated = null;

        foreach ($paths as $rawPath) {
            $isVideo = $mediaType === Story::TYPE_VIDEO;
            $finalPath = $isVideo ? $rawPath : $mediaService->convertStoredImageToWebp((string) $rawPath, $disk);

            $story = Story::create([
                'vendor_id' => auth()->id(),
                'media_type' => $mediaType,
                'media_path' => $finalPath,
                'image' => $isVideo ? null : $finalPath,
                'storage_disk' => $disk,
                'processing_status' => $isVideo ? Story::STATUS_PROCESSING : Story::STATUS_READY,
                'caption' => $data['caption'] ?? null,
                'link_url' => $data['link_url'] ?? null,
                'expires_at' => $expiresAt,
            ]);

            if ($isVideo) {
                ProcessStoryVideoJob::dispatch($story->id);
            }

            $lastCreated = $story;
        }

        return $lastCreated ?? Story::create([
            'vendor_id' => auth()->id(),
            'media_type' => $mediaType,
            'expires_at' => $expiresAt,
        ]);
    }
}
