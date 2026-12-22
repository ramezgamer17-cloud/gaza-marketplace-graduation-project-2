<?php

namespace App\Filament\Vendor\Resources\Stories;

use App\Filament\Forms\MediaUpload;
use App\Filament\Vendor\Resources\Stories\Pages\CreateStory;
use App\Filament\Vendor\Resources\Stories\Pages\EditStory;
use App\Filament\Vendor\Resources\Stories\Pages\ListStories;
use App\Models\Story;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StoryResource extends Resource
{
    protected static ?string $model = Story::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $navigationLabel = 'القصص اليومية';

    protected static ?string $modelLabel = 'قصة';

    protected static ?string $pluralModelLabel = 'القصص اليومية (24 ساعة)';

    protected static string|\UnitEnum|null $navigationGroup = 'متجري';

    protected static ?int $navigationSort = 4;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('vendor_id', auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Radio::make('media_type')
                ->label('نوع الوسائط')
                ->options([
                    Story::TYPE_IMAGE => 'صورة (تحويل تلقائي إلى WebP)',
                    Story::TYPE_VIDEO => 'فيديو قصير (حتى 30 ثانية / 15MB)',
                ])
                ->default(Story::TYPE_IMAGE)
                ->afterStateUpdated(fn ($set) => $set('media_path', []))
                ->inline()
                ->required()
                ->live(),

            MediaUpload::make('media_path')
                ->key(fn ($get) => 'story-file-'.($get('media_type') ?? Story::TYPE_IMAGE))
                ->label('ملف القصة')
                ->storyImages()
                ->disk(config('media.disk', 'public'))
                ->directory(fn ($get) => $get('media_type') === Story::TYPE_VIDEO ? 'stories/videos/raw' : 'stories')
                ->visibility('public')
                ->multiple(fn ($get, string $operation) => $operation === 'create' && $get('media_type') !== Story::TYPE_VIDEO)
                ->maxFiles(10)
                ->acceptedFileTypes(fn ($get) => $get('media_type') === Story::TYPE_VIDEO
                    ? ['video/mp4', 'video/webm', 'video/quicktime']
                    : ['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
                ->maxSize(fn ($get) => $get('media_type') === Story::TYPE_VIDEO
                    ? config('media.story.max_video_size_kb') : config('media.story.max_image_size_kb'))
                ->helperText(fn ($get) => $get('media_type') === Story::TYPE_VIDEO
                    ? 'فيديو حتى 30 ثانية و15 ميجابايت. تنتهي القصة بعد 24 ساعة.'
                    : 'حتى 5 ميجابايت لكل صورة. نضبط الأبعاد تلقائيًا ويمكنك القص بالقلم. تظهر كل صورة 10 ثوانٍ وتنتهي القصة بعد 24 ساعة.')
                ->required()
                ->columnSpanFull(),

            TextInput::make('caption')
                ->label('نص توضيحي')
                ->maxLength(255),

            TextInput::make('link_url')
                ->label('رابط مرفق (اختياري)')
                ->url()
                ->maxLength(255),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('media_type')
                    ->label('النوع')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => $state === Story::TYPE_VIDEO ? 'فيديو' : 'صورة')
                    ->color(fn (string $state) => $state === Story::TYPE_VIDEO ? 'info' : 'success'),

                TextColumn::make('caption')
                    ->label('الوصف')
                    ->limit(40)
                    ->placeholder('—'),

                TextColumn::make('processing_status')
                    ->label('حالة المعالجة')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        Story::STATUS_READY => 'جاهز',
                        Story::STATUS_PROCESSING => 'قيد المعالجة',
                        Story::STATUS_FAILED => 'فشل',
                        default => 'بانتظار',
                    })
                    ->color(fn (string $state) => match ($state) {
                        Story::STATUS_READY => 'success',
                        Story::STATUS_PROCESSING => 'warning',
                        Story::STATUS_FAILED => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('expires_at')
                    ->label('تنتهي في')
                    ->since(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStories::route('/'),
            'create' => CreateStory::route('/create'),
            'edit' => EditStory::route('/{record}/edit'),
        ];
    }
}
