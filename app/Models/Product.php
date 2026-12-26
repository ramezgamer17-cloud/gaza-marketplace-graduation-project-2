<?php

namespace App\Models;

use App\Notifications\CatalogUpdate;
use App\Notifications\Restocked;
use App\Services\MediaOptimizationService;
use App\Support\Money;
use App\Support\Slug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'category_id',
        'section_id',
        'name',
        'slug',
        'description',
        'price',
        'cost_price',
        'compare_at_price',
        'stock',
        'sku',
        'thumbnail',
        'images',
        'attributes',
        'is_active',
        'is_featured',
        'views_count',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'stock' => 'integer',
            'images' => 'array',
            'attributes' => 'array',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::created(fn (Product $product) => CatalogUpdate::publish($product, true));
        static::updated(function (Product $product) {
            if ($product->wasChanged(['stock', 'is_active']) && ((int) $product->getOriginal('stock') === 0 || $product->wasChanged('is_active'))) {
                Restocked::sendFor($product);
            }
            if ($product->wasChanged(['price', 'is_active'])) {
                CatalogUpdate::publish($product, $product->wasChanged('is_active'));
            }
        });

        static::creating(function (Product $product) {
            $product->slug ??= Slug::make($product->name);
        });

        static::saving(function (Product $product): void {
            $media = app(MediaOptimizationService::class);

            if ($product->isDirty('thumbnail') && $product->thumbnail) {
                $product->thumbnail = $media->convertStoredImageToWebp($product->thumbnail);
            }

            if ($product->isDirty('images') && is_array($product->images)) {
                $product->images = array_map(
                    fn ($img) => is_string($img) ? $media->convertStoredImageToWebp($img) : $img,
                    $product->images
                );
            }
        });
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(VendorSection::class, 'section_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorites')->withTimestamps();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeInStock(Builder $query): Builder
    {
        return $query->where('stock', '>', 0);
    }

    /**
     * منتجات معروضة فعلًا في السوق: المنتج مفعّل ومتجره مفعّل.
     */
    public function scopeVisibleInMarketplace(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereHas('vendor.vendorProfile', fn (Builder $q) => $q->where('is_active', true));
    }

    public function getSellingPriceAttribute(): float
    {
        return Money::roundedLineTotal($this->price, 1);
    }

    public function getDiscountPercentageAttribute(): ?int
    {
        if (! $this->compare_at_price || $this->compare_at_price <= $this->selling_price) {
            return null;
        }

        return (int) round((($this->compare_at_price - $this->selling_price) / $this->compare_at_price) * 100) ?: null;
    }
}
