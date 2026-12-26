<?php

namespace App\Models;

use App\Services\DeliveryAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class DeliveryProfile extends Model
{
    public const TYPE_DRIVER = 'driver';

    public const TYPE_MANAGER = 'manager';

    protected $hidden = ['base_latitude', 'base_longitude'];

    protected $fillable = [
        'user_id',
        'company_id',
        'type',
        'zone_id',
        'address',
        'vehicle_type',
        'base_longitude', 'base_latitude',
        'availability', 'eta_minutes', 'destinations', 'phone_verified', 'last_assignment_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'destinations' => 'array', 'phone_verified' => 'boolean', 'last_assignment_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $profile) {
            if ($profile->phone_verified && ! $profile->user()->whereNotNull('phone')->where('phone', '!=', '')->exists()) {
                throw ValidationException::withMessages(['phone_verified' => 'أضف رقم الجوال أولاً.']);
            }
        });

        static::saved(function (self $profile): void {
            $user = $profile->user;
            if (! $user) {
                return;
            }

            $roleName = $profile->type === self::TYPE_MANAGER ? 'delivery_manager' : 'delivery';
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

            if ($profile->is_active && ! $user->hasRole($roleName)) {
                $user->assignRole($roleName);
            }

            if ($profile->type === self::TYPE_DRIVER && $profile->is_active && $profile->availability !== 'offline'
                && ($profile->wasRecentlyCreated || $profile->wasChanged(['availability', 'is_active', 'company_id', 'zone_id', 'destinations', 'phone_verified', 'base_longitude', 'base_latitude']))) {
                DB::afterCommit(fn () => app(DeliveryAssignment::class)->retryWaiting());
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(DeliveryCompany::class, 'company_id');
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'zone_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeDrivers(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_DRIVER);
    }

    /** @return array<int, string> */
    public static function availableDriverOptions(?int $companyId, ?Order $order): array
    {
        $drivers = self::query()->drivers()->active()
            ->when($companyId, fn ($query) => $query->where('company_id', $companyId))
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->whereDoesntHave('user.deliveryOrders', fn ($query) => $query->whereIn('status', Order::DRIVER_BUSY_STATUSES))
            ->whereNotIn('user_id', $order?->rejected_delivery_driver_ids ?? [])
            ->with('user:id,name')
            ->get()->pluck('user.name', 'user_id');

        if ($order) {
            [$eligible] = app(DeliveryAssignment::class)->candidates($order);
            $drivers = $drivers->only($eligible->pluck('user_id')->all());
        }

        // Keep the current selection even if the company fell back to an independent driver.
        if ($order?->delivery_user_id && $order->delivery_company_id === $companyId && $order->deliveryUser) {
            $drivers->put($order->delivery_user_id, $order->deliveryUser->name);
        }

        return $drivers->sort()->all();
    }

    public function scopeManagers(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_MANAGER);
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->type === self::TYPE_MANAGER ? 'مدير شركة' : 'مندوب توصيل';
    }
}
