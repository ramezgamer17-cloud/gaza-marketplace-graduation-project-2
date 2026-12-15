<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    public const TYPE_PURCHASE_INTAKE = 'purchase_intake';

    public const TYPE_SALE = 'sale';

    public const TYPE_ADJUSTMENT = 'adjustment';

    public const TYPE_RETURN = 'return';

    protected $fillable = [
        'vendor_id',
        'product_id',
        'type',
        'quantity_change',
        'balance_after',
        'unit_cost',
        'total_cost',
        'reference_type',
        'reference_id',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'quantity_change' => 'integer',
            'balance_after' => 'integer',
            'unit_cost' => 'decimal:2',
            'total_cost' => 'decimal:2',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function typeLabels(): array
    {
        return [
            self::TYPE_PURCHASE_INTAKE => 'توريد مشتريات',
            self::TYPE_SALE => 'بيع طلب',
            self::TYPE_ADJUSTMENT => 'تسوية مخزون',
            self::TYPE_RETURN => 'مرتجع',
        ];
    }
}
