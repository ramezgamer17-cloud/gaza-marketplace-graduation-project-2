@extends('layouts.app')
@section('title', 'رمز استعادة الحساب')
@section('content')
@include('auth.recovery-style')
<section class="recovery-card" dir="rtl" aria-labelledby="code-title">
    <div class="recovery-icon" aria-hidden="true">
        <svg width="27" height="27" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="10" width="14" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/></svg>
    </div>
    <div class="rc-steps" aria-label="الخطوة الثانية من خطوتين"><span class="active"></span><span class="active"></span></div>
    <h1 id="code-title">تحقق من بريدك</h1>
    <p class="rc-description">لم تصلك الرسالة؟ تفقّد مجلد الرسائل غير المرغوب فيها (Spam).</p>
    <p class="rc-description">أدخل الرمز المرسل إلى <bdi>{{ session('reset_email') }}</bdi> واختر كلمة مرور جديدة.</p>
    @if($errors->any()) <p class="rc-message rc-error" role="alert">{{ $errors->first() }}</p> @endif
    @if(session('status')) <p class="rc-message" role="status">{{ session('status') }}</p> @endif
    <form method="post" action="{{ route('password.update-code') }}">
        @csrf
        <label class="rc-field">رمز التحقق
            <input class="rc-code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" dir="ltr" required placeholder="000000">
        </label>
        @foreach (['password' => 'كلمة المرور الجديدة', 'password_confirmation' => 'تأكيد كلمة المرور'] as $name => $label)
            <label class="rc-field">{{ $label }}
                <input type="password" name="{{ $name }}" autocomplete="new-password" minlength="8" required>
            </label>
        @endforeach
        <button class="rc-submit" type="submit">حفظ كلمة المرور</button>
    </form>
    <div class="rc-links">
        <form method="post" action="{{ route('password.resend-code') }}">
            @csrf
            <button type="submit">إعادة إرسال الرمز</button>
        </form>
        <a href="{{ route('password.request') }}">تغيير البريد</a>
    </div>
</section>
@endsection
