<?php

namespace App\Filament\Vendor\Resources\Orders;

use App\Filament\Vendor\Resources\Orders\Pages\EditOrder;
use App\Filament\Vendor\Resources\Orders\Pages\ListOrders;
use App\Filament\Vendor\Resources\Orders\RelationManagers\ItemsRelationManager;
use App\Models\Order;
use App\Services\Fulfilment;
use App\Services\OrderStateMachine;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static ?string $recordTitleAttribute = 'order_number';

    protected static ?string $modelLabel = 'طلب';

    protected static ?string $pluralModelLabel = 'طلبات متجري';

    protected static string|\UnitEnum|null $navigationGroup = 'الطلبات';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->released()->where('vendor_id', auth()->id());
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getModel()::query()
            ->where('vendor_id', auth()->id())
            ->where('status', Order::STATUS_PENDING_CONFIRMATION)
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function statusColors(): array
    {
        return [
            Order::STATUS_PENDING_CONFIRMATION => 'warning',
            Order::STATUS_CONFIRMED => 'info',
            Order::STATUS_PREPARING => 'info',
            Order::STATUS_READY_FOR_PICKUP => 'success',
            Order::STATUS_ASSIGNED => 'primary',
            Order::STATUS_OUT_FOR_DELIVERY => 'primary',
            Order::STATUS_DELIVERED => 'success',
            Order::STATUS_DELIVERY_FAILED => 'danger',
            Order::STATUS_CANCELLED => 'danger',
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('status')
                    ->label('حالة التجهيز (المتجر)')
                    ->options(Order::vendorStatuses())
                    ->in(array_keys(Order::vendorStatuses()))
                    ->disabled(fn (?Order $record) => $record !== null && array_key_exists($record->status, Order::courierStatuses()))
                    ->helperText('يقتصر تحكم التاجر على مراحل التجهيز فقط؛ مراحل التوصيل تُدار حصريًا من المندوب.')
                    ->required(fn (?Order $record) => $record === null || ! array_key_exists($record->status, Order::courierStatuses())),

                Textarea::make('notes')
                    ->label('ملاحظات للزبون')
                    ->rows(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('fulfilment')->label('الاستلام')->badge()->formatStateUsing(fn ($state) => match ($state) {
                    'pickup' => 'استلام شخصي','express' => 'مستعجل',default => 'توصيل'
                }),
                TextColumn::make('payment_status')->label('الدفع')->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'paid' => 'مدفوع', 'refunded' => 'مسترد', default => 'لم يُحصّل',
                    }),
                TextColumn::make('order_number')
                    ->label('رقم الفاتورة')
                    ->searchable()
                    ->copyable()
                    ->weight('bold'),

                TextColumn::make('customer.name')
                    ->label('الزبون')
                    ->searchable()
                    ->description(fn (Order $record) => $record->customer_phone),

                TextColumn::make('items_count')
                    ->label('العناصر')
                    ->counts('items')
                    ->badge(),

                TextColumn::make('total')
                    ->label('الإجمالي')
                    ->formatStateUsing(fn ($state) => Money::format($state))
                    ->sortable(),

                TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Order::statusLabels()[$state] ?? $state)
                    ->color(fn (string $state) => static::statusColors()[$state] ?? 'gray'),

                TextColumn::make('shipping_address')
                    ->label('عنوان التوصيل')
                    ->limit(35)
                    ->tooltip(fn (Order $record) => $record->shipping_address)
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label('التاريخ')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('حالة الطلب')
                    ->options(Order::statusLabels()),
            ])
            ->recordActions([
                Action::make('confirmCollection')->label('تم تسليم الطلب للزبون')
                    ->visible(fn (Order $record) => $record->isPickup() && $record->status === Order::STATUS_READY)
                    ->schema([TextInput::make('code')->label('رمز الزبون بعد تحصيل المبلغ')->required()->rules(['digits:4'])])
                    ->action(fn (Order $record, array $data) => app(Fulfilment::class)->collect($record, auth()->user(), $data['code'])),
                Action::make('startPreparing')
                    ->label('بدء التحضير')
                    ->icon('heroicon-m-fire')
                    ->color('info')
                    ->visible(fn (Order $record) => in_array($record->status, [
                        Order::STATUS_PENDING_CONFIRMATION,
                        Order::STATUS_CONFIRMED,
                    ], true))
                    ->action(function (Order $record) {
                        app(OrderStateMachine::class)->transition($record, Order::STATUS_PREPARING, auth()->user());
                        Notification::make()
                            ->title('تم بدء تحضير الطلب')
                            ->info()
                            ->send();
                    }),

                Action::make('markReady')
                    ->label('جاهز للاستلام')
                    ->icon('heroicon-m-check-badge')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('تجهيز الطلب للاستلام')
                    ->modalDescription(fn (Order $record) => $record->isPickup() ? 'سيُبلغ الزبون بأن طلبه جاهز للاستلام من المتجر.' : 'سيتم تحويل الطلب إلى «جاهز للاستلام» وإرسال إشعار فوري للمندوب المتاح.')
                    ->visible(fn (Order $record) => in_array($record->status, [
                        Order::STATUS_PENDING_CONFIRMATION,
                        Order::STATUS_CONFIRMED,
                        Order::STATUS_PREPARING,
                    ], true))
                    ->action(function (Order $record) {
                        $updated = app(OrderStateMachine::class)->transition(
                            $record,
                            Order::STATUS_READY_FOR_PICKUP,
                            auth()->user()
                        );

                        if ($updated->isPickup()) {
                            Notification::make()->title('تم إبلاغ الزبون بجاهزية الطلب للاستلام')->success()->send();

                            return;
                        }
                        $driver = $updated->deliveryUser;

                        if ($driver) {
                            Notification::make()
                                ->title('تم تجهيز الطلب')
                                ->body('أُسند الطلب وأُشعر المندوب: '.$driver->name)
                                ->success()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('تم تجهيز الطلب')
                            ->body('بانتظار مندوب متفرّغ. سيُسنَد الطلب تلقائيًا عند توفّر مندوب مناسب.')
                            ->warning()
                            ->send();
                    }),

                EditAction::make()->label('إدارة'),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            ItemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'edit' => EditOrder::route('/{record}/edit'),
        ];
    }
}
