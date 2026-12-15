<?php

namespace App\Filament\Vendor\Resources\InventoryMovements;

use App\Filament\Vendor\Resources\InventoryMovements\Pages\ListInventoryMovements;
use App\Models\InventoryMovement;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InventoryMovementResource extends Resource
{
    protected static ?string $model = InventoryMovement::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationLabel = 'سجل حركات المخزون';

    protected static ?string $modelLabel = 'حركة مخزون';

    protected static ?string $pluralModelLabel = 'حركات المخزون';

    protected static string|\UnitEnum|null $navigationGroup = 'المشتريات والمخزون';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('vendor_id', auth()->id());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('product.name')->label('المنتج')->searchable(),
                TextColumn::make('type')
                    ->label('النوع')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => InventoryMovement::typeLabels()[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        InventoryMovement::TYPE_PURCHASE_INTAKE => 'success',
                        InventoryMovement::TYPE_SALE => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('quantity_change')->label('الكمية'),
                TextColumn::make('balance_after')->label('الرصيد بعد الحركة'),
                TextColumn::make('unit_cost')->label('تكلفة الوحدة')->money('ILS'),
                TextColumn::make('notes')->label('ملاحظات')->limit(35),
                TextColumn::make('created_at')->label('التاريخ')->since(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventoryMovements::route('/'),
        ];
    }
}
