<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;

class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'vendor']);
    }

    public function view(User $user, Supplier $supplier): bool
    {
        return $user->hasRole('admin') || (int) $supplier->vendor_id === (int) $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('vendor');
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $user->hasRole('admin') || (int) $supplier->vendor_id === (int) $user->id;
    }

    public function delete(User $user, Supplier $supplier): bool
    {
        return $user->hasRole('admin') || (int) $supplier->vendor_id === (int) $user->id;
    }
}
