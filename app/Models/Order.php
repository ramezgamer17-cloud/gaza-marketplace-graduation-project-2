<?php

namespace App\Models;

use App\Events\OrderReadyForPickupEvent;
use App\Notifications\CatalogUpdate;
use App\Notifications\OrderAssignedToDriver;
use App\Notifications\OrderStatusChanged;
use App\Notifications\Restocked;
use App\Services\DeliveryAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Order extends Model
{
    use HasFactory;

    // مسار تجهيز التاجر (Vendor Fulfillment Pipeline)
    public const STATUS_PENDING_CONFIRMATION = 'pending_confirmation';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_PREPARING = 'preparing';

    public const STATUS_READY_FOR_PICKUP = 'ready_for_pickup';

    // مسار التوصيل للمندوب (Courier Delivery Pipeline)
    public const STATUS_ASSIGNED = 'assigned';

    public const STATUS_OUT_FOR_DELIVERY = 'out_for_delivery';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_DELIVERY_FAILED = 'delivery_failed';

    public const STATUS_CANCELLED = 'cancelled';

    // ثوابت متوافقة مع الإصدارات والاختبارات السابقة
    public const STATUS_PENDING = self::STATUS_PENDING_CONFIRMATION;

    public const STATUS_READY = self::STATUS_READY_FOR_PICKUP;

    public const STATUS_SHIPPED = self::STATUS_OUT_FOR_DELIVERY;

    public const DRIVER_BUSY_STATUSES = [
        self::STATUS_PENDING, self::STATUS_CONFIRMED, self::STATUS_PREPARING,
        self::STATUS_READY, self::STATUS_ASSIGNED, self::STATUS_OUT_FOR_DELIVERY,
    ];

    protected $hidden = ['pickup_code'];

    public function awaitsPayment(): bool
    {
        return $this->payment_method === 'jawwal_pay' && $this->payment_status !== 'paid';
    }

    public function scopeAwaitingPayment(Builder $query): Builder
    {
        return $query->where('payment_method', 'jawwal_pay')->where('payment_status', 'unpaid')
            ->whereIn('status', self::DRIVER_BUSY_STATUSES);
    }

    public function scopeReleased(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('payment_method', '!=', 'jawwal_pay')
            ->orWhere('payment_status', 'paid'));
    }

    public function isPickup(): bool
    {
        return $this->fulfilment === 'pickup';
    }

    protected $fillable = [
        'order_number',
        'origin_zone_id', 'fulfilment', 'pickup_code', 'waiting_reason', 'express_fee',
        'user_id',
        'vendor_id',
        'delivery_user_id',
        'delivery_company_id',
        'delivery_zone_id',
        'rejected_delivery_company_ids',
        'rejected_delivery_driver_ids',
        'delivery_accepted_at',
        'customer_confirmed_at',
        'delivery_rejection_reason',
        'status',
        'payment_method',
        'payment_status',
        'payment_reference',
        'payment_phone',
        'payment_code',
        'subtotal',
        'delivery_fee',
        'total',
        'customer_name',
        'customer_phone',
        'shipping_address',
        'notes',
        'delivered_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'pickup_code' => 'encrypted',
            'delivery_fee' => 'decimal:2',
            'total' => 'decimal:2',
            'rejected_delivery_company_ids' => 'array',
            'rejected_delivery_driver_ids' => 'array',
            'delivery_accepted_at' => 'datetime',
            'customer_confirmed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // رقم مؤقت قصير يمنع التعارض، ثم يتحول إلى رقم تسلسلي دائم بعد الحفظ
        static::creating(function (Order $order) {
            $order->order_number ??= 'TMP-'.Str::lower(Str::random(12));
            $order->status ??= self::STATUS_PENDING_CONFIRMATION;
        });

        static::updating(function (Order $order) {
            if ($order->awaitsPayment() && ($order->isDirty(['delivery_user_id', 'delivery_company_id']) && ($order->delivery_user_id || $order->delivery_company_id)
                || $order->isDirty('status') && $order->status !== self::STATUS_CANCELLED)) {
                throw ValidationException::withMessages(['status' => 'الفاتورة بانتظار الدفع.']);
            }
            if ($order->isPickup() && $order->isDirty('status') && $order->status === self::STATUS_CANCELLED) {
                if ($order->payment_status === 'paid') {
                    throw ValidationException::withMessages(['status' => 'أعد المبلغ أولاً قبل إلغاء الطلب المدفوع.']);
                }
                $order->pickup_code = null;
            }
            if ($order->isPickup() && ($order->delivery_company_id || $order->delivery_user_id ||
                in_array($order->status, [self::STATUS_ASSIGNED, self::STATUS_SHIPPED, self::STATUS_DELIVERY_FAILED], true) ||
                ($order->isDirty('status') && (in_array($order->getOriginal('status'), [self::STATUS_CANCELLED, self::STATUS_DELIVERED], true)
                    || ($order->status === self::STATUS_DELIVERED && $order->pickup_code !== null))))) {
                throw ValidationException::withMessages(['status' => 'تحقق من رمز الاستلام لدى المتجر.']);
            }
        });

        static::updated(function (Order $order) {
            if ($order->wasChanged(['delivery_user_id', 'delivery_company_id', 'waiting_reason'])) {
                DB::table('dispatch_history')->insert(['order_id' => $order->id, 'driver_id' => $order->delivery_user_id,
                    'company_id' => $order->delivery_company_id, 'actor_id' => auth()->id(), 'reason' => $order->waiting_reason ?: $order->delivery_rejection_reason, 'created_at' => now()]);
            }
            if (($order->isPickup() || $order->awaitsPayment()) && $order->wasChanged('status') && $order->status === self::STATUS_CANCELLED) {
                foreach ($order->items as $item) {
                    $product = Product::withTrashed()->lockForUpdate()->find($item->product_id);
                    if (! $product) {
                        continue;
                    }
                    $product->increment('stock', $item->quantity);
                    if (! $order->awaitsPayment() || InventoryMovement::where('reference_type', self::class)
                        ->where('reference_id', $order->id)->where('product_id', $product->id)
                        ->where('type', InventoryMovement::TYPE_SALE)->exists()) {
                        InventoryMovement::create(['vendor_id' => $order->vendor_id, 'product_id' => $product->id,
                            'type' => InventoryMovement::TYPE_RETURN, 'quantity_change' => $item->quantity, 'balance_after' => $product->stock,
                            'unit_cost' => $item->unit_cost ?? 0, 'total_cost' => $item->quantity * ($item->unit_cost ?? 0),
                            'reference_type' => Order::class, 'reference_id' => $order->id, 'notes' => 'إلغاء حجز الطلب', 'created_by' => auth()->id() ?? $order->vendor_id]);
                    }
                    if (! $product->trashed()) {
                        Restocked::sendFor($product);
                    }
                }
            }
            if ($order->wasChanged('status') && $order->customer) {
                $order->customer->notify(new OrderStatusChanged($order));
            }

            if ($order->wasChanged('status') && ! $order->isPickup() && $order->status === self::STATUS_READY) {
                OrderReadyForPickupEvent::dispatch($order);
            } elseif ($order->wasChanged('delivery_user_id') && $order->delivery_user_id && ! $order->isTerminal()) {
                $order->deliveryUser()->first()?->notify(new OrderAssignedToDriver($order));
                $driver = $order->deliveryUser()->first();
                if ($driver && $order->customer) {
                    $order->customer->notify(new CatalogUpdate([
                        'dispatch_id' => $order->id, 'driver_id' => $driver->id, 'title' => 'تعيين مندوب للطلب '.$order->order_number,
                        'body' => $driver->name.' · '.$driver->phone, 'url' => route('orders.tracking', $order, false),
                    ]));
                }
            }

            // أرشفة محادثة التوصيل تلقائيًا بمجرد انتهاء التوصيل أو إلغاء الطلب
            $finished = $order->wasChanged('status') && $order->isTerminal();
            if ($finished) {
                Conversation::query()
                    ->where('order_id', $order->id)
                    ->where('channel_type', Conversation::CHANNEL_USER_COURIER)
                    ->where('is_archived', false)
                    ->update([
                        'is_archived' => true,
                        'archived_at' => now(),
                    ]);
            }

            $previousDriver = $order->getOriginal('delivery_user_id');
            if ($previousDriver && ($finished || $order->wasChanged('delivery_user_id'))) {
                DB::afterCommit(fn () => app(DeliveryAssignment::class)->offerNextOrder($previousDriver, $order->id));
            }
        });

        static::created(function (Order $order) {
            if (str_starts_with((string) $order->order_number, 'TMP-')) {
                $order->forceFill([
                    'order_number' => static::formatInvoiceNumber($order->id),
                ])->saveQuietly();
            }
        });
    }

    public static function formatInvoiceNumber(int $id): string
    {
        return 'INV-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    /**
     * حالات تجهيز المتجر فقط (ممنوع على البائع تجاوزها لمراحل التوصيل).
     *
     * @return array<string, string>
     */
    public static function vendorStatuses(): array
    {
        return [
            self::STATUS_PENDING_CONFIRMATION => 'بانتظار تأكيد المتجر',
            self::STATUS_CONFIRMED => 'تم تأكيد الطلب',
            self::STATUS_PREPARING => 'قيد التحضير',
            self::STATUS_READY_FOR_PICKUP => 'جاهز للاستلام',
            self::STATUS_CANCELLED => 'ملغي',
        ];
    }

    /**
     * حالات التوصيل المسموحة للمندوب فقط.
     *
     * @return array<string, string>
     */
    public static function courierStatuses(): array
    {
        return [
            self::STATUS_ASSIGNED => 'مُسند للمندوب',
            self::STATUS_OUT_FOR_DELIVERY => 'في الطريق للتوصيل',
            self::STATUS_DELIVERED => 'تم التوصيل',
            self::STATUS_DELIVERY_FAILED => 'تعذر التوصيل',
        ];
    }

    /**
     * حالات التحكم المسموح بها للمندوب داخل نماذج التحديث.
     *
     * @return array<string, string>
     */
    public static function courierActionableStatuses(): array
    {
        return [
            self::STATUS_OUT_FOR_DELIVERY => 'في الطريق للتوصيل',
            self::STATUS_DELIVERED => 'تم التوصيل',
            self::STATUS_DELIVERY_FAILED => 'تعذر التوصيل',
        ];
    }

    public static function statusLabels(): array
    {
        return [
            self::STATUS_PENDING_CONFIRMATION => 'بانتظار تأكيد المتجر',
            self::STATUS_CONFIRMED => 'تم تأكيد الطلب',
            self::STATUS_PREPARING => 'قيد التحضير',
            self::STATUS_READY_FOR_PICKUP => 'جاهز للاستلام',
            self::STATUS_ASSIGNED => 'مُسند للمندوب',
            self::STATUS_OUT_FOR_DELIVERY => 'في الطريق للتوصيل',
            self::STATUS_DELIVERED => 'تم التوصيل',
            self::STATUS_DELIVERY_FAILED => 'تعذر التوصيل',
            self::STATUS_CANCELLED => 'ملغي',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }

    public function deliveryUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_user_id');
    }

    public function deliveryCompany(): BelongsTo
    {
        return $this->belongsTo(DeliveryCompany::class, 'delivery_company_id');
    }

    public function deliveryZone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'delivery_zone_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function scopeForVendor(Builder $query, int $vendorId): Builder
    {
        return $query->where('vendor_id', $vendorId);
    }

    public function scopeForDelivery(Builder $query, int $deliveryUserId): Builder
    {
        return $query->where('delivery_user_id', $deliveryUserId);
    }

    public function scopeStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [
            self::STATUS_DELIVERED,
            self::STATUS_DELIVERY_FAILED,
            self::STATUS_CANCELLED,
        ], true);
    }
}
