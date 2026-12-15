<?php

namespace App\Policies;

use App\Models\Story;
use App\Models\User;

class StoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'vendor']);
    }

    public function view(User $user, Story $story): bool
    {
        return $user->hasRole('admin') || (int) $story->vendor_id === (int) $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('vendor');
    }

    public function update(User $user, Story $story): bool
    {
        return $user->hasRole('admin') || (int) $story->vendor_id === (int) $user->id;
    }

    public function delete(User $user, Story $story): bool
    {
        return $user->hasRole('admin') || (int) $story->vendor_id === (int) $user->id;
    }
}
