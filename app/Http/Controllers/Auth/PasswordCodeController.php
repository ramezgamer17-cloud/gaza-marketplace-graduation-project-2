<?php

namespace App\Http\Controllers\Auth;

use App\Services\PasswordResetCodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PasswordCodeController
{
    public function send(Request $request, PasswordResetCodes $codes): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|email|max:255']);
        if (! $codes->mailConfigured()) {
            return back()->withErrors(['email' => 'خدمة إرسال البريد غير متاحة حالياً. حاول لاحقاً.']);
        }
        $email = mb_strtolower(trim($data['email']));
        $codes->send($email);
        $request->session()->put('reset_email', $email);

        return redirect()->route('password.code')->with('status', 'إذا كان البريد مرتبطًا بحساب، سيصلك رمز الاستعادة خلال دقائق.');
    }

    public function form(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('reset_email')) {
            return redirect()->route('password.request');
        }

        return view('auth.reset-code');
    }

    public function resend(Request $request, PasswordResetCodes $codes): RedirectResponse
    {
        $email = $request->session()->get('reset_email');
        if (! $email) {
            return redirect()->route('password.request');
        }
        if (! $codes->mailConfigured()) {
            return back()->withErrors(['code' => 'خدمة إرسال البريد غير متاحة حالياً. حاول لاحقاً.']);
        }
        $codes->send($email);

        return back()->with('status', 'إذا كان البريد مرتبطًا بحساب، سيصلك رمز جديد عند السماح بإعادة الإرسال.');
    }

    public function reset(Request $request, PasswordResetCodes $codes): RedirectResponse
    {
        $email = $request->session()->get('reset_email');
        if (! $email) {
            return redirect()->route('password.request');
        }
        $data = $request->validate([
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], ['code.digits' => 'أدخل رمزًا من 6 أرقام.', 'password.confirmed' => 'كلمتا المرور غير متطابقتين.']);

        if (! $codes->reset($email, $data['code'], $data['password'])) {
            return back()->withErrors(['code' => 'الرمز غير صالح أو انتهت صلاحيته. اطلب رمزًا جديدًا.']);
        }
        $request->session()->forget('reset_email');

        return redirect()->route('login')->with('status', 'تم تغيير كلمة المرور. سجّل الدخول بكلمتك الجديدة.');
    }
}
