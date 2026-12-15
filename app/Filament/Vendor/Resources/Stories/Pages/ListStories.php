<?php

namespace App\Filament\Vendor\Resources\Stories\Pages;

use App\Filament\Vendor\Resources\Stories\StoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStories extends ListRecords
{
    protected static string $resource = StoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('إضافة قصة 24 ساعة'),
        ];
    }
}
