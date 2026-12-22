<?php

namespace App\Filament\Delivery\Resources\Orders;

use App\Filament\Delivery\Resources\Orders\Pages\EditOrder;
use App\Filament\Delivery\Resources\Orders\Pages\ListOrders;
use App\Filament\Delivery\Resources\Orders\RelationManagers\ItemsRelationManager;
use App\Models\Order;
use App\Services\DeliveryAssignment;
use App\Services\OrderStateMachine;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?string $recordTitleAttribute = 'order_number';

    protected static ?string $modelLabel = 'طلب';

    protected static ?string $pluralModelLabel = 'طلباتي';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('delivery_user_id', auth()->id());
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()
            ->whereIn('status', [
                Order::STATUS_READY_FOR_PICKUP,
                Order::STATUS_ASSIGNED,
                Order::STATUS_OUT_FOR_DELIVERY,
            ])
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'info';
    }

    public static function statusColors(): array
    {
        return [
            Order::STATUS_READY_FOR_PICKUP => 'warning',
            Order::STATUS_ASSIGNED => 'info',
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
                    ->label('حالة التوصيل')
                    ->options(Order::courierActionableStatuses())
                    ->in(array_keys(Order::courierActionableStatuses()))
                    ->disabled(fn (?Order $record) => $record !== null && ! in_array($record->status, [
                        Order::STATUS_READY_FOR_PICKUP,
                        Order::STATUS_ASSIGNED,
                        Order::STATUS_OUT_FOR_DELIVERY,
                        Order::STATUS_DELIVERY_FAILED,
                    ], true))
                    ->helperText(fn (?Order $record) => match ($record?->status) {
                        Order::STATUS_PENDING, Order::STATUS_CONFIRMED, Order::STATUS_PREPARING => 'انتظر تجهيز المتجر للطلب. سيصلك إشعار عند الجاهزية.',
                        Order::STATUS_READY, Order::STATUS_ASSIGNED => 'الطلب جاهز. توجّه إلى المتجر وابدأ التوصيل بعد الاستلام.',
                        default => 'حدّث حالة التوصيل حسب تقدّم المهمة.',
                    })
                    ->required(fn (?Order $record) => $record !== null && in_array($record->status, [
                        Order::STATUS_READY_FOR_PICKUP,
                        Order::STATUS_ASSIGNED,
                        Order::STATUS_OUT_FOR_DELIVERY,
                    ], true)),

                Textarea::make('notes')
                    ->label('ملاحظات التوصيل')
                    ->rows(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('order_number')
                    ->label('رقم الفاتورة')
                    ->searchable()
                    ->copyable()
                    ->weight('bold'),

                TextColumn::make('customer.name')
                    ->label('الزبون')
                    ->description(fn (Order $record) => $record->customer_phone),

                TextColumn::make('vendor.name')
                    ->label('المتجر')
                    ->description(fn (Order $record) => $record->vendor?->vendorProfile?->store_name),

                TextColumn::make('shipping_address')
                    ->label('عنوان التوصيل')
                    ->limit(40)
                    ->tooltip(fn (Order $record) => $record->shipping_address)
                    ->wrap(),

                TextColumn::make('total')
                    ->label('الإجمالي')
                    ->formatStateUsing(fn ($state) => Money::format($state))
                    ->sortable(),

                TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Order::statusLabels()[$state] ?? $state)
                    ->color(fn (string $state) => static::statusColors()[$state] ?? 'gray'),

                TextColumn::make('delivery_accepted_at')
                    ->label('القبول')
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'مقبول' : 'بانتظار قبولك')
                    ->color(fn ($state) => $state ? 'success' : 'warning'),

                TextColumn::make('created_at')
                    ->label('التاريخ')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('الحالة')
                    ->options(Order::courierStatuses()),
            ])
            ->recordActions([
                Action::make('accept')
                    ->label('قبول المهمة')
                    ->icon('heroicon-m-check-circle')
                    ->color('success')
                    ->visible(fn (Order $record) => $record->delivery_accepted_at === null && ! $record->isTerminal())
                    ->action(function (Order $record) {
                        app(DeliveryAssignment::class)->acceptByDriver($record, auth()->user());
                        Notification::make()
                            ->title('تم قبول مهمة التوصيل')
                            ->body('يمكنك الآن بدء التوصيل عندما يكون الطلب جاهزًا.')
                            ->success()
                            ->send();
                    }),

                Action::make('reject')
                    ->label('اعتذار عن الطلب')
                    ->icon('heroicon-m-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('الاعتذار عن المهمة')
                    ->modalDescription('سنبحث عن مندوب آخر متفرّغ لهذا الطلب.')
                    ->visible(fn (Order $record) => $record->delivery_accepted_at === null && ! $record->isTerminal())
                    ->action(function (Order $record) {
                        app(DeliveryAssignment::class)->rejectByDriver($record, auth()->user(), 'اعتذار المندوب');
                        Notification::make()
                            ->title('تم الاعتذار عن الطلب')
                            ->body($record->fresh()->delivery_user_id ? 'تم تحويل الطلب لمندوب آخر.' : 'بانتظار مندوب متفرّغ.')
                            ->warning()
                            ->send();
                    }),

                Action::make('start')
                    ->label('بدء التوصيل')
                    ->icon('heroicon-m-truck')
                    ->color('primary')
                    ->visible(fn (Order $record) => in_array($record->status, [
                        Order::STATUS_READY_FOR_PICKUP,
                        Order::STATUS_ASSIGNED,
                    ], true))
                    ->action(function (Order $record) {
                        app(OrderStateMachine::class)->transition(
                            $record,
                            Order::STATUS_OUT_FOR_DELIVERY,
                            auth()->user()
                        );
                        Notification::make()->title('أنت الآن في الطريق للتوصيل')->info()->send();
                    }),

                Action::make('deliver')
                    ->label('تم التوصيل')
                    ->icon('heroicon-m-check-badge')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Order $record) => $record->status === Order::STATUS_OUT_FOR_DELIVERY)
                    ->action(function (Order $record) {
                        app(OrderStateMachine::class)->transition(
                            $record,
                            Order::STATUS_DELIVERED,
                            auth()->user()
                        );
                        Notification::make()->title('تم تسليم الطلب بنجاح')->success()->send();
                    }),

                Action::make('fail')
                    ->label('تعذر التوصيل')
                    ->icon('heroicon-m-exclamation-triangle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Order $record) => $record->status === Order::STATUS_OUT_FOR_DELIVERY)
                    ->action(function (Order $record) {
                        app(OrderStateMachine::class)->transition(
                            $record,
                            Order::STATUS_DELIVERY_FAILED,
                            auth()->user()
                        );
                        Notification::make()->title('تم تسجيل تعذر التوصيل')->danger()->send();
                    }),

                EditAction::make()->label('تفاصيل'),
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
