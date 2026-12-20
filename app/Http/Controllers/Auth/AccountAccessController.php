<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AccountAccessController
{
    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|email|max:255']);
        try {
            Password::sendResetLink($data);
        } catch (\Throwable $error) {
            report($error);
        }

        return back()->with('status', 'إذا كان البريد مرتبطًا بحساب، سيصلك رابط لتعيين كلمة مرور جديدة. راجع مجلد الرسائل غير المرغوبة أيضًا.');
    }

    public function form(string $token): View
    {
        return view('auth.recovery', compact('token'));
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:8|confirmed',
        ], ['password.confirmed' => 'كلمتا المرور غير متطابقتين.', 'password.min' => 'استخدم 8 أحرف على الأقل.']);

        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'تم تغيير كلمة المرور. سجّل الدخول بكلمتك الجديدة.')
            : back()->withErrors(['email' => 'الرابط غير صالح أو انتهت صلاحيته. اطلب رابطًا جديدًا.']);
    }

    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect()->route('profile.show')->with('status', 'تم تأكيد بريدك الإلكتروني.');
    }

    public function resend(Request $request): RedirectResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            try {
                $request->user()->sendEmailVerificationNotification();
            } catch (\Throwable $error) {
                report($error);

                return back()->with('error', 'تعذّر إرسال الرابط. حاول مجددًا لاحقًا.');
            }
        }

        return back()->with('status', 'راجع بريدك الإلكتروني لإتمام التحقق.');
    }
}
