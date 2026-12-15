<?php

namespace App\Http\Middleware;

use Filament\Http\Middleware\Authenticate as BaseAuthenticate;

class FilamentAuthenticate extends BaseAuthenticate
{
    /**
     * توجيه جميع الزوار غير المسجلين إلى صفحة تسجيل الدخول الموحدة.
     */
    protected function redirectTo($request): ?string
    {
        return route('login');
    }
}
