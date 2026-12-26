<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class PushSubscription extends Model
{
    use HasUuids;

    public const COOKIE = 'souq_push_device';

    protected $fillable = ['user_id', 'endpoint_hash', 'subscription'];

    protected $hidden = ['subscription', 'endpoint_hash'];

    protected function casts(): array
    {
        return ['subscription' => 'encrypted:array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function configured(): bool
    {
        return filled(config('webpush.public_key')) && filled(config('webpush.private_key'));
    }

    public static function eligible(User $user): bool
    {
        return $user->is_active && ($user->hasAnyRole(['vendor', 'delivery_manager', 'delivery'])
            || DB::table('stock_watches')->where('user_id', $user->id)->exists()
            || $user->notifications()->whereNotNull('data->catalog_id')->exists() || $user->favorites()->exists() || StoreFavorite::where('user_id', $user->id)->exists());
    }

    public static function currentDevice(User $user): ?self
    {
        $id = request()->cookie(self::COOKIE);

        return $id ? self::where('user_id', $user->id)->find($id) : null;
    }
}
