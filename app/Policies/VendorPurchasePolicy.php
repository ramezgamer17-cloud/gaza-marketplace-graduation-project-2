<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VendorPurchase;

class VendorPurchasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'vendor']);
    }

    public function view(User $user, VendorPurchase $purchase): bool
    {
        return $user->hasRole('admin') || (int) $purchase->vendor_id === (int) $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('vendor');
    }

    public function update(User $user, VendorPurchase $purchase): bool
    {
        return $user->hasRole('admin') || (int) $purchase->vendor_id === (int) $user->id;
    }

    public function delete(User $user, VendorPurchase $purchase): bool
    {
        return $user->hasRole('admin') || (int) $purchase->vendor_id === (int) $user->id;
    }
}
