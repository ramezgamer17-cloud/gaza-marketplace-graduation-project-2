<?php

namespace App\Filament\Vendor\Resources\Purchases;

use App\Filament\Vendor\Resources\Purchases\Pages\CreateVendorPurchase;
use App\Filament\Vendor\Resources\Purchases\Pages\EditVendorPurchase;
use App\Filament\Vendor\Resources\Purchases\Pages\ListVendorPurchases;
use App\Models\Product;
use App\Models\VendorPurchase;
use App\Services\ProcurementService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class VendorPurchaseResource extends Resource
{
    protected static ?string $model = VendorPurchase::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?string $navigationLabel = 'فواتير المشتريات';

    protected static ?string $modelLabel = 'فاتورة مشتريات';

    protected static ?string $pluralModelLabel = 'فواتير المشتريات';

    protected static string|\UnitEnum|null $navigationGroup = 'المشتريات والمخزون';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('vendor_id', auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('supplier_id')
                ->label('المورد')
                ->relationship('supplier', 'name', fn (Builder $query) => $query->where('vendor_id', auth()->id()))
                ->searchable()
                ->preload(),

            TextInput::make('supplier_invoice_number')
                ->label('رقم فاتورة المورد')
                ->maxLength(80),

            Select::make('status')
                ->label('الحالة')
                ->options(VendorPurchase::statusLabels())
                ->default(VendorPurchase::STATUS_ORDERED)
                ->required(),

            Select::make('payment_status')
                ->label('حالة الدفع')
                ->options([
                    VendorPurchase::PAYMENT_UNPAID => 'غير مدفوعة',
                    VendorPurchase::PAYMENT_PARTIAL => 'مدفوعة جزئياً',
                    VendorPurchase::PAYMENT_PAID => 'مدفوعة بالكامل',
                ])
                ->default(VendorPurchase::PAYMENT_UNPAID)
                ->required(),

            TextInput::make('tax_amount')->label('الضريبة')->numeric()->default(0),
            TextInput::make('shipping_cost')->label('الشحن')->numeric()->default(0),
            TextInput::make('discount_amount')->label('الخصم')->numeric()->default(0),
            TextInput::make('paid_amount')->label('المبلغ المدفوع')->numeric()->default(0),

            Repeater::make('items')
                ->label('الأصناف')
                ->relationship()
                ->schema([
                    Select::make('product_id')
                        ->label('المنتج')
                        ->options(fn () => Product::where('user_id', auth()->id())->pluck('name', 'id'))
                        ->searchable()
                        ->required(),

                    TextInput::make('ordered_quantity')
                        ->label('الكمية المطلوبة')
                        ->numeric()
                        ->minValue(1)
                        ->default(1)
                        ->required(),

                    TextInput::make('unit_cost')
                        ->label('تكلفة الوحدة')
                        ->numeric()
                        ->minValue(0)
                        ->required(),
                ])
                ->columns(3)
                ->minItems(1)
                ->columnSpanFull(),

            Textarea::make('notes')->label('ملاحظات')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('purchase_number')->label('رقم الفاتورة')->searchable()->sortable(),
                TextColumn::make('supplier.name')->label('المورد')->placeholder('—'),
                TextColumn::make('total_cost')->label('الإجمالي')->money('ILS'),
                TextColumn::make('reconciliation_discrepancy')->label('فرق المطابقة')->money('ILS'),
                TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => VendorPurchase::statusLabels()[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        VendorPurchase::STATUS_RECEIVED, VendorPurchase::STATUS_RECONCILED => 'success',
                        VendorPurchase::STATUS_PARTIALLY_RECEIVED => 'warning',
                        VendorPurchase::STATUS_CANCELLED => 'danger',
                        default => 'info',
                    }),
                TextColumn::make('created_at')->label('التاريخ')->date('Y-m-d'),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('receive')
                    ->label('استلام المخزون')
                    ->icon('heroicon-o-archive-box-arrow-down')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (VendorPurchase $record) => in_array($record->status, [
                        VendorPurchase::STATUS_DRAFT,
                        VendorPurchase::STATUS_ORDERED,
                        VendorPurchase::STATUS_PARTIALLY_RECEIVED,
                    ], true))
                    ->action(function (VendorPurchase $record): void {
                        app(ProcurementService::class)->receiveStock($record, [], auth()->user());
                        Notification::make()->title('تم استلام المخزون وتحديث متوسط التكلفة المرجح.')->success()->send();
                    }),

                Action::make('reconcile')
                    ->label('مطابقة الفاتورة')
                    ->icon('heroicon-o-check-badge')
                    ->color('info')
                    ->form([
                        TextInput::make('invoiced_total')
                            ->label('إجمالي فاتورة المورد الفعلية')
                            ->numeric()
                            ->required(),
                        TextInput::make('supplier_invoice_number')
                            ->label('رقم فاتورة المورد'),
                    ])
                    ->visible(fn (VendorPurchase $record) => $record->status === VendorPurchase::STATUS_RECEIVED)
                    ->action(function (VendorPurchase $record, array $data): void {
                        app(ProcurementService::class)->reconcileInvoice(
                            $record,
                            (float) $data['invoiced_total'],
                            $data['supplier_invoice_number'] ?? null
                        );
                        Notification::make()->title('تمت مطابقة الفاتورة بنجاح.')->success()->send();
                    }),

                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVendorPurchases::route('/'),
            'create' => CreateVendorPurchase::route('/create'),
            'edit' => EditVendorPurchase::route('/{record}/edit'),
        ];
    }
}
