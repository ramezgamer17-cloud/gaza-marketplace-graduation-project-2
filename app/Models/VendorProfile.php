<?php

namespace App\Models;

use App\Services\MediaOptimizationService;
use App\Support\Slug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VendorProfile extends Model
{
    use HasFactory;

    /**
     * أنواع المتاجر المتاحة على المنصة.
     */
    public static function storeTypes(): array
    {
        return [
            'restaurant' => 'مطعم',
            'supermarket' => 'سوبرماركت',
            'vegetables' => 'خضار وفواكه',
            'electronics' => 'أدوات كهربائية',
            'plumbing' => 'سباكة',
            'clothing' => 'ملابس',
            'pharmacy' => 'صيدلية',
            'bakery' => 'مخبز',
            'other' => 'أخرى',
        ];
    }

    protected $fillable = [
        'user_id',
        'store_name',
        'slug',
        'description',
        'logo',
        'cover',
        'theme_color',
        'store_type',
        'phone',
        'address',
        'opens_at',
        'closes_at',
        'maps_url',
        'zone_id',
        'area_id',
        'latitude',
        'longitude',
        'delivery_fee',
        'delivery_time',
        'is_delivery_enabled',
        'is_active',
        'is_featured',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'delivery_fee' => 'decimal:2',
            'is_delivery_enabled' => 'boolean',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
        ];
    }

    public function isCatalogOnly(): bool
    {
        return ! ($this->is_delivery_enabled ?? true);
    }

    public function isOpenNow(): bool
    {
        if (! $this->opens_at && ! $this->closes_at) {
            return true;
        }
        if (! $this->opens_at || ! $this->closes_at) {
            return false;
        }
        $now = now('Asia/Gaza')->format('H:i');
        $open = substr($this->opens_at, 0, 5);
        $close = substr($this->closes_at, 0, 5);

        return $open < $close ? $now >= $open && $now < $close
            : $open !== $close && ($now >= $open || $now < $close);
    }

    public static function displayHour(string $time): string
    {
        [$hour, $minute] = explode(':', $time);

        return ((int) $hour % 12 ?: 12).($minute === '00' ? '' : ':'.$minute)
            .((int) $hour < 12 ? ' صباحًا' : ' مساءً');
    }

    public function assertOpen(): void
    {
        if (! $this->isOpenNow()) {
            throw new \RuntimeException("متجر «{$this->store_name}» مغلق ولا يستقبل طلبات حاليًا. يفتح الساعة ".self::displayHour($this->opens_at).' بتوقيت غزة.');
        }
    }

    protected static function booted(): void
    {
        static::creating(function (VendorProfile $profile) {
            $profile->slug ??= Slug::make($profile->store_name);
        });

        static::saving(function (VendorProfile $profile): void {
            if ($profile->exists
                && $profile->isDirty('store_type')
                && $profile->getOriginal('store_type') !== $profile->store_type
                && ! (auth()->check() && auth()->user()->hasRole('admin'))) {
                $profile->is_active = false;
            }

            $media = app(MediaOptimizationService::class);

            if ($profile->isDirty('logo') && $profile->logo) {
                $profile->logo = $media->convertStoredImageToWebp($profile->logo);
            }

            if ($profile->isDirty('cover') && $profile->cover) {
                $profile->cover = $media->convertStoredImageToWebp($profile->cover);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'zone_id');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'area_id');
    }

    /**
     * العنوان المعروض للزبون: المنطقة + الحي + التفاصيل.
     */
    public function getFullAddressAttribute(): string
    {
        return collect([$this->zone?->name, $this->area?->name, $this->address])
            ->filter()
            ->implode(' - ');
    }

    public function manageableBy(?User $user): bool
    {
        return $this->is_active && $user?->is_active && $user->id === (int) $this->user_id && $user->hasRole('vendor');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(StoreFavorite::class);
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(StoreRating::class);
    }

    public function isFavoritedBy(?int $userId): bool
    {
        if (! $userId) {
            return false;
        }

        return $this->favorites()->where('user_id', $userId)->exists();
    }

    public function ratingAverage(): float
    {
        return round((float) $this->ratings()->avg('rating'), 1);
    }

    public function ratingCount(): int
    {
        return $this->ratings()->count();
    }
}
