<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;

class UserProfileController extends Controller
{
    public function show(User $user): View
    {
        abort_unless($user->is_active, 404);

        $user->load('vendorProfile');

        return view('users.show', compact('user'));
    }
}
