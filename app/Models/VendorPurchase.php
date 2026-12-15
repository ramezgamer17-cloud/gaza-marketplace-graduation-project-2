<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class VendorPurchase extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ORDERED = 'ordered';

    public const STATUS_PARTIALLY_RECEIVED = 'partially_received';

    public const STATUS_RECEIVED = 'received';

    public const STATUS_RECONCILED = 'reconciled';

    public const STATUS_CANCELLED = 'cancelled';

    public const PAYMENT_UNPAID = 'unpaid';

    public const PAYMENT_PARTIAL = 'partial';

    public const PAYMENT_PAID = 'paid';

    protected $fillable = [
        'purchase_number',
        'vendor_id',
        'supplier_id',
        'supplier_invoice_number',
        'status',
        'payment_status',
        'subtotal',
        'tax_amount',
        'shipping_cost',
        'discount_amount',
        'total_cost',
        'paid_amount',
        'invoiced_total',
        'reconciliation_discrepancy',
        'reconciled_at',
        'received_at',
        'invoice_attachment',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'shipping_cost' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total_cost' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'invoiced_total' => 'decimal:2',
            'reconciliation_discrepancy' => 'decimal:2',
            'reconciled_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $purchase): void {
            if (! $purchase->purchase_number) {
                $purchase->purchase_number = 'PO-' . now()->format('ymd') . '-' . strtoupper(Str::random(5));
            }
        });
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(VendorPurchaseItem::class);
    }

    public static function statusLabels(): array
    {
        return [
            self::STATUS_DRAFT => 'مسودة',
            self::STATUS_ORDERED => 'تم الطلب',
            self::STATUS_PARTIALLY_RECEIVED => 'استلام جزئي',
            self::STATUS_RECEIVED => 'تم الاستلام',
            self::STATUS_RECONCILED => 'تمت المطابقة',
            self::STATUS_CANCELLED => 'ملغاة',
        ];
    }
}
