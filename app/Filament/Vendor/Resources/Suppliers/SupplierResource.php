<?php

namespace App\Filament\Vendor\Resources\Suppliers;

use App\Filament\Vendor\Resources\Suppliers\Pages\CreateSupplier;
use App\Filament\Vendor\Resources\Suppliers\Pages\EditSupplier;
use App\Filament\Vendor\Resources\Suppliers\Pages\ListSuppliers;
use App\Models\Supplier;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationLabel = 'الموردون';

    protected static ?string $modelLabel = 'مورد';

    protected static ?string $pluralModelLabel = 'الموردون';

    protected static string|\UnitEnum|null $navigationGroup = 'المشتريات والمخزون';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('vendor_id', auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('اسم المورد')->required()->maxLength(255),
            TextInput::make('phone')->label('الجوال')->tel()->maxLength(25),
            TextInput::make('email')->label('البريد')->email()->maxLength(255),
            TextInput::make('address')->label('العنوان')->maxLength(255),
            TextInput::make('tax_number')->label('الرقم الضريبي')->maxLength(50),
            Toggle::make('is_active')->label('نشط')->default(true),
            Textarea::make('notes')->label('ملاحظات')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('المورد')->searchable()->sortable(),
                TextColumn::make('phone')->label('الجوال')->placeholder('—'),
                TextColumn::make('address')->label('العنوان')->limit(30)->placeholder('—'),
                IconColumn::make('is_active')->label('نشط')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSuppliers::route('/'),
            'create' => CreateSupplier::route('/create'),
            'edit' => EditSupplier::route('/{record}/edit'),
        ];
    }
}
