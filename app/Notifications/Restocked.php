<?php

namespace App\Notifications;

use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class Restocked
{
    public static function sendFor(?Product $item): void
    {
        if (! $item?->is_active || $item->stock < 1 || ! $item->vendor?->vendorProfile?->is_active) {
            return;
        }
        DB::transaction(function () use ($item) {
            $watch = DB::table('stock_watches')->where('product_id', $item->id);
            $ids = (clone $watch)->lockForUpdate()->pluck('user_id');
            if ($ids->isEmpty()) {
                return;
            }
            $data = ['catalog_id' => $item->id, 'title' => 'عاد المنتج للمخزون', 'body' => $item->name,
                'url' => route('stores.show', $item->vendor->vendorProfile, false)];
            User::whereKey($ids)->where('is_active', true)->eachById(fn ($u) => $u->notify(new CatalogUpdate($data)));
            $watch->whereIn('user_id', $ids)->delete();
        });
    }
}
