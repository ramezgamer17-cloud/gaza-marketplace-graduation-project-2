@extends('layouts.app')
@section('title', 'استعادة الحساب')
@section('content')
@include('auth.recovery-style')
<section class="recovery-card" dir="rtl" aria-labelledby="recovery-title">
    <div class="recovery-icon" aria-hidden="true">
        <svg width="27" height="27" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="m4 7 8 6 8-6"/></svg>
    </div>
    <div class="rc-steps" aria-label="الخطوة الأولى من خطوتين"><span class="active"></span><span></span></div>
    <h1 id="recovery-title">نسيت كلمة المرور؟</h1>
    <p class="rc-description">لم تصلك الرسالة؟ تفقّد مجلد الرسائل غير المرغوب فيها (Spam).</p>
    <p class="rc-description">أدخل بريد حسابك وسنرسل لك رمز تحقق لاستعادة الدخول.</p>
    @if($errors->any()) <p class="rc-message rc-error" role="alert">{{ $errors->first() }}</p> @endif
    @if(session('status')) <p class="rc-message" role="status">{{ session('status') }}</p> @endif
    <form method="post" action="{{ route('password.email') }}">
        @csrf
        <label class="rc-field">البريد الإلكتروني
            <input name="email" type="email" dir="ltr" autocomplete="email" placeholder="name@example.com" required value="{{ old('email') }}">
        </label>
        <button class="rc-submit" type="submit">إرسال رمز التحقق</button>
    </form>
    <div class="rc-links"><a href="{{ route('login') }}">العودة لتسجيل الدخول</a></div>
</section>
@endsection
