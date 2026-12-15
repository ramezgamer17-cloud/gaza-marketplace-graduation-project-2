<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorPurchaseItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'vendor_purchase_id',
        'product_id',
        'product_name',
        'ordered_quantity',
        'received_quantity',
        'unit_cost',
        'landed_unit_cost',
        'line_total',
    ];

    protected function casts(): array
    {
        return [
            'ordered_quantity' => 'integer',
            'received_quantity' => 'integer',
            'unit_cost' => 'decimal:2',
            'landed_unit_cost' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $item): void {
            if ($item->product_id && ! $item->product_name) {
                $item->product_name = Product::find($item->product_id)?->name ?? 'منتج';
            }

            $qty = max(0, (int) $item->ordered_quantity);
            $cost = (float) $item->unit_cost;
            $item->line_total = round($qty * $cost, 2);

            if ((float) $item->landed_unit_cost <= 0) {
                $item->landed_unit_cost = $cost;
            }
        });
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(VendorPurchase::class, 'vendor_purchase_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
