<?php

namespace App\Notifications;

use App\Models\Favorite;
use App\Models\Product;
use App\Models\User;
use App\Support\Money;
use Illuminate\Notifications\Notification;

class CatalogUpdate extends Notification
{
    public function __construct(private array $details) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return $this->details;
    }

    public static function publish(Product $product, bool $new): void
    {
        if (! $product->is_active || ($new && $product->stock < 1) || ! $product->vendor?->is_active) {
            return;
        }
        $store = $product->vendor->vendorProfile;
        if (! $store?->is_active || ($product->section_id && ! $product->section?->is_active)) {
            return;
        }
        $ids = $new ? $store->favorites()->select('user_id')
            : Favorite::where('product_id', $product->id)->select('user_id');
        $details = [
            'catalog_id' => $product->id,
            'title' => $new ? 'جديد في '.$store->store_name : 'تغيّر سعر '.$product->name,
            'body' => ($new ? $product->name.' · ' : 'السعر الجديد ').Money::format($product->selling_price),
            'url' => route('stores.show', $store, false),
        ];
        User::whereIn('id', $ids)->where('is_active', true)->whereKeyNot($product->user_id)
            ->eachById(fn ($user) => $user->notify(new self($details)));
    }
}
