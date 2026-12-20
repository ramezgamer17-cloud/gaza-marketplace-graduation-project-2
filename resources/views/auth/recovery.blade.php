@extends('layouts.app')
@section('title', 'استعادة الحساب')
@section('content')
<form method="post" action="{{ route(isset($token) ? 'password.update' : 'password.email') }}" class="mx-auto my-10 max-w-md space-y-5 rounded-3xl bg-white p-6 shadow-sm">
    @csrf
    <h1 class="text-xl font-bold">{{ isset($token) ? 'تعيين كلمة مرور جديدة' : 'نسيت كلمة المرور؟' }}</h1>
    @if ($errors->any()) <p role="alert" class="text-red-600">{{ $errors->first() }}</p> @endif
    @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
    <label class="block">البريد الإلكتروني
        <input class="mt-2 w-full rounded-xl border p-3" dir="ltr" name="email" type="email" autocomplete="email" required value="{{ old('email', request()->string('email')->toString()) }}">
    </label>
    @isset($token)
        <input type="hidden" name="token" value="{{ $token }}">
        @foreach (['password' => 'كلمة المرور الجديدة', 'password_confirmation' => 'تأكيد كلمة المرور'] as $name => $label)
            <label class="block">{{ $label }}
                <input class="mt-2 w-full rounded-xl border p-3" type="password" name="{{ $name }}" autocomplete="new-password" minlength="8" required>
            </label>
        @endforeach
        <a href="{{ route('password.request') }}" class="block underline">طلب رابط جديد</a>
    @endisset
    <button class="w-full rounded-xl bg-emerald-700 p-3 font-bold text-white">{{ isset($token) ? 'حفظ كلمة المرور' : 'إرسال رابط الاستعادة' }}</button>
    <a class="block text-center underline" href="{{ route('login') }}">العودة لتسجيل الدخول</a>
</form>
@endsection
