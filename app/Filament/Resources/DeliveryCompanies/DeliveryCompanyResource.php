<?php

namespace App\Filament\Resources\DeliveryCompanies;

use App\Filament\Forms\MediaUpload;
use App\Filament\Resources\DeliveryCompanies\Pages\CreateDeliveryCompany;
use App\Filament\Resources\DeliveryCompanies\Pages\EditDeliveryCompany;
use App\Filament\Resources\DeliveryCompanies\Pages\ListDeliveryCompanies;
use App\Filament\Resources\DeliveryCompanies\RelationManagers\DriversRelationManager;
use App\Models\DeliveryCompany;
use App\Models\DeliveryZone;
use App\Models\User;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class DeliveryCompanyResource extends Resource
{
    protected static ?string $model = DeliveryCompany::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'شركة توصيل';

    protected static ?string $pluralModelLabel = 'شركات التوصيل';

    protected static string|\UnitEnum|null $navigationGroup = 'التوصيل';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        $count = DeliveryCompany::query()->where('is_active', false)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('اسم الشركة')
                    ->required()
                    ->maxLength(255),

                TextInput::make('phone')
                    ->label('هاتف الشركة')
                    ->tel()
                    ->maxLength(20),

                TextInput::make('email')
                    ->label('البريد الإلكتروني')
                    ->email()
                    ->maxLength(255),

                Select::make('zone_id')
                    ->label('منطقة العمل')
                    ->options(fn () => DeliveryZone::query()->regions()->pluck('name', 'id'))
                    ->searchable(),

                Select::make('pickup_zones')->multiple()->label('مناطق استلام إضافية')->options(fn () => DeliveryZone::regions()->pluck('name', 'id')),
                Select::make('destinations')->multiple()->label('وجهات التسليم (فارغ للكل)')->options(fn () => DeliveryZone::regions()->pluck('name', 'id')),
                TimePicker::make('shift_start')->seconds(false)->label('بدء الدوام')->requiredWith('shift_end'),
                TimePicker::make('shift_end')->seconds(false)->label('نهاية الدوام')->requiredWith('shift_start'),
                TextInput::make('address')
                    ->label('العنوان')
                    ->maxLength(255)
                    ->columnSpanFull(),

                MediaUpload::make('logo')
                    ->label('الشعار')
                    ->image()
                    ->disk('public')
                    ->directory('delivery/companies'),

                Select::make('manager_id')
                    ->label('مدير الشركة')
                    ->options(fn () => User::query()
                        ->whereHas('roles', fn ($query) => $query->where('name', 'delivery_manager'))
                        ->orderBy('name')
                        ->pluck('name', 'id'))
                    ->searchable()
                    ->placeholder('بدون مدير')
                    ->helperText('أنشئ المستخدم بدور «مدير شركة توصيل» من شاشة المستخدمين أولًا.'),

                Toggle::make('is_active')
                    ->label('شركة مفعّلة')
                    ->default(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('logo')
                    ->label('الشعار')
                    ->disk('public')
                    ->circular(),

                TextColumn::make('name')
                    ->label('الشركة')
                    ->searchable()
                    ->sortable()
                    ->description(fn (DeliveryCompany $record) => $record->phone),

                TextColumn::make('zone.name')
                    ->label('المنطقة')
                    ->badge()
                    ->placeholder('—'),

                TextColumn::make('manager.name')
                    ->label('المدير')
                    ->placeholder('بدون مدير'),

                TextColumn::make('drivers_count')
                    ->label('المناديب')
                    ->counts('drivers')
                    ->badge(),

                TextColumn::make('orders_count')
                    ->label('الطلبات')
                    ->counts('orders')
                    ->badge()
                    ->color('info'),

                IconColumn::make('is_active')
                    ->label('مفعّلة')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('zone_id')
                    ->label('المنطقة')
                    ->relationship('zone', 'name'),

                TernaryFilter::make('is_active')
                    ->label('الحالة')
                    ->trueLabel('المفعّلة')
                    ->falseLabel('قيد المراجعة'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            DriversRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDeliveryCompanies::route('/'),
            'create' => CreateDeliveryCompany::route('/create'),
            'edit' => EditDeliveryCompany::route('/{record}/edit'),
        ];
    }
}
