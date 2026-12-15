<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

class DeliveryProfile extends Model
{
    public const TYPE_DRIVER = 'driver';

    public const TYPE_MANAGER = 'manager';

    protected $fillable = [
        'user_id',
        'company_id',
        'type',
        'zone_id',
        'address',
        'vehicle_type',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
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

    public function scopeManagers(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_MANAGER);
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->type === self::TYPE_MANAGER ? 'مدير شركة' : 'مندوب توصيل';
    }
}
