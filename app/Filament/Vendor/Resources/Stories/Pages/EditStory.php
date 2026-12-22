<?php

namespace App\Filament\Vendor\Resources\Stories\Pages;

use App\Filament\Vendor\Resources\Stories\StoryResource;
use App\Jobs\ProcessStoryVideoJob;
use App\Models\Story;
use Filament\Resources\Pages\EditRecord;

class EditStory extends EditRecord
{
    protected static string $resource = StoryResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (($data['media_path'] ?? null) === $this->record->media_path) {
            return $data;
        }

        $video = $data['media_type'] === Story::TYPE_VIDEO;
        $data['image'] = $video ? null : $data['media_path'];
        $data['processed_path'] = null;
        $data['storage_disk'] = config('media.disk', 'public');
        $data['processing_status'] = $video ? Story::STATUS_PROCESSING : Story::STATUS_READY;

        return $data;
    }

    protected function afterSave(): void
    {
        if ($this->record->isVideo() && $this->record->wasChanged('media_path')) {
            ProcessStoryVideoJob::dispatch($this->record)->afterCommit();
        }
    }
}
