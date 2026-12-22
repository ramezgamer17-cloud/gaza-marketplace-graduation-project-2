@extends('layouts.app')

@section('title', 'حسابي')

@section('content')

    @php
        $panelUrl = \App\Support\RoleHome::url($user);
        $uploadLimit = config('media.image.profile_upload_mb');
        $hasPanel = in_array($panelUrl, ['/admin', '/vendor', '/delivery', '/company'], true);
        $panelLabel = match ($panelUrl) {
            '/admin' => 'لوحة الأدمن',
            '/vendor' => 'لوحة البائع',
            '/delivery' => 'لوحة التوصيل',
            '/company' => 'لوحة الشركة',
            default => null,
        };
    @endphp

    @if ($errors->hasAny(['name', 'phone', 'address', 'avatar', 'cover']))
        <div role="alert" class="relative z-10 mb-8 rounded-xl bg-rose-50 p-4 text-sm text-rose-800">
            <strong>لم تُحفظ التغييرات.</strong>
            {{ $errors->first() }}
            <a href="#profile-edit" class="underline">مراجعة البيانات</a>
        </div>
    @endif

    {{-- الغلاف بعرض الشاشة --}}
    <div style="width:100vw; margin-inline:calc(50% - 50vw); margin-top:-24px; height:clamp(190px,24vw,330px); background:linear-gradient(110deg,#064c3b,#08745c 55%,#173e83); {{ $user->cover ? "background-image:url('".Storage::disk('public')->url($user->cover)."');background-size:cover;background-position:center" : '' }}">
    </div>

    {{-- بطاقة الحساب (زجاجية شفافة فوق الغلاف) --}}
    <section class="glass-card relative z-10 -mt-10 mb-5 rounded-3xl">
        <div class="px-5 pb-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div class="flex items-end gap-4">
                    <span class="profile-avatar -mt-16 block size-28 shrink-0 bg-primary text-2xl font-extrabold text-white {{ $user->avatar ? 'cursor-zoom-in' : '' }}"
                          @if ($user->avatar) data-avatar="{{ Storage::disk('public')->url($user->avatar) }}" @endif>
                        @if ($user->avatar)
                            <img src="{{ Storage::disk('public')->url($user->avatar) }}" alt="{{ $user->name }}" class="size-full object-cover">
                        @else
                            <span class="grid size-full place-items-center">{{ mb_substr($user->name, 0, 1) }}</span>
                        @endif
                    </span>

                    <div class="min-w-0 pb-1">
                        <h1 class="truncate text-lg font-extrabold text-ink">{{ $user->name }}</h1>
                        <p class="mt-0.5 text-xs text-gray-500" dir="ltr">{{ $user->email }}</p>
                        <p class="mt-1 flex flex-wrap gap-1 text-[10px] font-bold">
                            @foreach ($user->getRoleNames() as $role)
                                <span class="rounded-lg bg-primary/10 px-2 py-0.5 text-primary">
                                    {{ match ($role) { 'admin' => 'أدمن', 'vendor' => 'بائع', 'delivery' => 'مندوب توصيل', 'delivery_manager' => 'مدير شركة توصيل', default => 'زبون' } }}
                                </span>
                            @endforeach
                        </p>
                    </div>
                </div>

                @if ($hasPanel && $panelLabel)
                    <a href="{{ $panelUrl }}"
                       class="rounded-xl bg-primary px-4 py-2 text-xs font-bold text-white transition hover:bg-primary-600">
                        {{ $panelLabel }}
                    </a>
                @endif
            </div>

            {{-- إحصاءات سريعة --}}
            <div class="mt-4 grid grid-cols-3 gap-2">
                <a href="{{ route('orders.index') }}" class="rounded-2xl bg-gray-50 p-3 text-center transition hover:bg-gray-100">
                    <span class="block text-lg font-extrabold text-ink">{{ $ordersCount }}</span>
                    <span class="text-[11px] text-gray-500">طلباتي</span>
                </a>
                <div class="rounded-2xl bg-gray-50 p-3 text-center">
                    <span class="block text-lg font-extrabold text-ink">{{ $favoritesCount }}</span>
                    <span class="text-[11px] text-gray-500">المفضلة</span>
                </div>
                <a href="{{ route('cart.index') }}" class="rounded-2xl bg-gray-50 p-3 text-center transition hover:bg-gray-100">
                    <span class="block text-lg font-extrabold text-ink">{{ $user->cart?->items()->sum('quantity') ?? 0 }}</span>
                    <span class="text-[11px] text-gray-500">في السلة</span>
                </a>
            </div>
        </div>
    </section>

    @unless ($user->hasVerifiedEmail())
        <form method="post" action="{{ route('verification.send') }}" class="mb-4 rounded-2xl bg-white p-4 text-sm">
            @csrf
            تأكد من بريدك الإلكتروني بفتح رابط التحقق المرسل إلى <bdi>{{ $user->email }}</bdi>
            <button class="font-bold underline">إعادة إرسال رابط التحقق</button>
        </form>
    @endunless
    @include('partials.order-push')

    {{-- بيانات المتجر للبائع --}}
    @if ($user->vendorProfile)
        <section class="mb-4 rounded-2xl border border-gray-100 bg-white p-4">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="grid size-11 place-items-center overflow-hidden rounded-full bg-primary/10 text-sm font-extrabold text-primary"
                          @if ($user->vendorProfile->logo) style="background-image:url('{{ Storage::disk('public')->url($user->vendorProfile->logo) }}');background-size:cover;background-position:center" @endif>
                        @unless ($user->vendorProfile->logo){{ mb_substr($user->vendorProfile->store_name, 0, 1) }}@endunless
                    </span>
                    <div>
                        <p class="text-sm font-bold text-ink">{{ $user->vendorProfile->store_name }}</p>
                        <p class="text-[11px] {{ $user->vendorProfile->is_active ? 'text-emerald-600' : 'text-amber-600' }}">
                            {{ $user->vendorProfile->is_active ? 'المتجر مفعّل ويظهر في السوق' : 'المتجر بانتظار موافقة الإدارة' }}
                        </p>
                    </div>
                </div>
                @if ($user->vendorProfile->is_active)
                    <a href="{{ route('stores.show', $user->vendorProfile) }}" class="text-[11px] font-bold text-primary hover:underline">عرض المتجر</a>
                @endif
            </div>
        </section>
    @endif

    {{-- بيانات التوصيل --}}
    @if ($user->deliveryProfile)
        <section class="mb-4 rounded-2xl border border-gray-100 bg-white p-4">
            <p class="text-sm font-bold text-ink">{{ $user->deliveryProfile->type_label }}</p>
            <p class="mt-1 text-[11px] text-gray-500">
                المنطقة: {{ $user->deliveryProfile->zone?->name ?? '—' }}
                · الشركة: {{ $user->deliveryProfile->company?->name ?? 'بدون شركة' }}
                · الحالة: {{ $user->deliveryProfile->is_active ? 'مفعّل' : 'قيد المراجعة' }}
            </p>
        </section>
    @endif

    {{-- إكمال بيانات الحساب (بائع / توصيل) — لا يظهر للأدمن --}}
    @unless ($user->hasRole('admin'))
    <section class="mb-4 rounded-3xl border border-gray-100 bg-white p-5">
        <h2 class="text-sm font-extrabold">إكمال بيانات الحساب</h2>
        <p class="mt-1 text-[11px] text-gray-500">
            يمكنك تطوير حسابك إلى بائع أو مندوب توصيل/مدير شركة، أو استكمال بياناتك الناقصة من هنا.
        </p>

        <div class="mt-3 space-y-2">
            {{-- بائع --}}
            <details class="rounded-2xl border border-gray-100 p-3" @if ($user->vendorProfile) open @endif>
                <summary class="cursor-pointer text-xs font-bold text-ink">
                    بيانات البائع / المتجر
                    @if ($user->vendorProfile)
                        <span class="ms-1 rounded-lg px-2 py-0.5 text-[10px] {{ $user->vendorProfile->is_active ? 'bg-emerald-50 text-emerald-600' : 'bg-amber-50 text-amber-600' }}">
                            {{ $user->vendorProfile->is_active ? 'مفعّل' : 'قيد المراجعة' }}
                        </span>
                    @endif
                </summary>

                <form method="POST" action="{{ route('profile.complete') }}" class="mt-3 space-y-3">
                    @csrf
                    <input type="hidden" name="account_type" value="vendor">

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-600">اسم المتجر <span class="text-red-500">*</span></label>
                            <input name="store_name" value="{{ old('store_name', $user->vendorProfile?->store_name) }}" required
                                   class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/15">
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-600">نوع المتجر <span class="text-red-500">*</span></label>
                            <select name="store_type" required
                                    class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/15">
                                <option value="">اختر النوع…</option>
                                @foreach ($storeTypes as $value => $label)
                                    <option value="{{ $value }}" @selected($user->vendorProfile?->store_type === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-600">المنطقة <span class="text-red-500">*</span></label>
                            <select name="zone_id" data-zone required
                                    class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/15">
                                <option value="">اختر…</option>
                                @foreach ($regions as $region)
                                    <option value="{{ $region->id }}" @selected($user->vendorProfile?->zone_id === $region->id)>{{ $region->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-600">الحي <span class="text-red-500">*</span></label>
                            <select name="area_id" data-area data-selected="{{ $user->vendorProfile?->area_id }}" required
                                    class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/15">
                                <option value="">اختر المنطقة أولًا…</option>
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-semibold text-gray-600">باقي العنوان <span class="text-red-500">*</span></label>
                            <input name="address" value="{{ old('address', $user->vendorProfile?->address) }}" required
                                   placeholder="شارع الجلاء - بجانب المسجد"
                                   class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/15">
                        </div>
                    </div>

                    <button type="submit" class="rounded-xl bg-primary px-4 py-2 text-xs font-bold text-white">
                        {{ $user->vendorProfile ? 'تحديث بيانات المتجر' : 'افتح متجرًا' }}
                    </button>
                </form>
            </details>

            {{-- توصيل --}}
            <details class="rounded-2xl border border-gray-100 p-3" @if ($user->deliveryProfile) open @endif>
                <summary class="cursor-pointer text-xs font-bold text-ink">
                    بيانات التوصيل
                    @if ($user->deliveryProfile)
                        <span class="ms-1 rounded-lg px-2 py-0.5 text-[10px] {{ $user->deliveryProfile->is_active ? 'bg-emerald-50 text-emerald-600' : 'bg-amber-50 text-amber-600' }}">
                            {{ $user->deliveryProfile->is_active ? 'مفعّل' : 'قيد المراجعة' }}
                        </span>
                    @endif
                </summary>

                <form method="POST" action="{{ route('profile.complete') }}" class="mt-3 space-y-3">
                    @csrf
                    <input type="hidden" name="account_type" value="delivery">

                    <div class="grid grid-cols-2 gap-2">
                        <label class="cursor-pointer">
                            <input type="radio" name="delivery_type" value="driver" class="peer sr-only"
                                   @checked($user->deliveryProfile?->type !== 'manager')>
                            <span class="block rounded-xl border-2 border-gray-100 px-3 py-2 text-center text-xs font-bold transition peer-checked:border-secondary peer-checked:bg-secondary/10">مندوب توصيل</span>
                        </label>
                        <label class="cursor-pointer">
                            <input type="radio" name="delivery_type" value="manager" class="peer sr-only"
                                   @checked($user->deliveryProfile?->type === 'manager')>
                            <span class="block rounded-xl border-2 border-gray-100 px-3 py-2 text-center text-xs font-bold transition peer-checked:border-secondary peer-checked:bg-secondary/10">مدير شركة</span>
                        </label>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-600">منطقة العمل <span class="text-red-500">*</span></label>
                            <select name="zone_id" required
                                    class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/15">
                                <option value="">اختر…</option>
                                @foreach ($regions as $region)
                                    <option value="{{ $region->id }}" @selected($user->deliveryProfile?->zone_id === $region->id)>{{ $region->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-600">الشركة</label>
                            <select name="company_id"
                                    class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/15">
                                <option value="">بدون شركة (مستقل)</option>
                                @foreach ($companies as $company)
                                    <option value="{{ $company->id }}" @selected($user->deliveryProfile?->company_id === $company->id)>{{ $company->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-semibold text-gray-600">أو أنشئ شركة جديدة (لمدير الشركة)</label>
                            <input name="company_name" value="{{ old('company_name') }}"
                                   placeholder="مثال: توصيل غزة السريع"
                                   class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/15">
                        </div>
                    </div>

                    <button type="submit" class="rounded-xl bg-secondary px-4 py-2 text-xs font-bold text-white">
                        {{ $user->deliveryProfile ? 'تحديث بيانات التوصيل' : 'انضم كوصول' }}
                    </button>
                </form>
            </details>
        </div>
    </section>
    @endunless

    {{-- تعديل البيانات --}}
    <section class="rounded-3xl border border-gray-100 bg-white p-5">
        <h2 class="mb-4 text-sm font-extrabold">تعديل البيانات</h2>

        <form id="profile-edit" method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data"
              data-upload-limit="{{ $uploadLimit }}" class="scroll-mt-36 space-y-4">
            @csrf

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="name" class="mb-1 block text-xs font-semibold text-gray-600">الاسم</label>
                    <input id="name" name="name" value="{{ old('name', $user->name) }}" required
                           class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/15">
                </div>

                <div>
                    <label for="phone" class="mb-1 block text-xs font-semibold text-gray-600">رقم الجوال</label>
                    <input id="phone" name="phone" value="{{ old('phone', $user->phone) }}" dir="ltr"
                           class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-left text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/15">
                </div>

                <div class="sm:col-span-2">
                    <label for="address" class="mb-1 block text-xs font-semibold text-gray-600">العنوان</label>
                    <input id="address" name="address" value="{{ old('address', $user->address) }}"
                           class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/15">
                </div>

                @foreach (['avatar' => 'الصورة الشخصية', 'cover' => 'صورة الغلاف'] as $field => $label)
                    <div class="min-w-0" data-image-field>
                        <label for="{{ $field }}" class="mb-1 block text-xs font-semibold text-gray-600">{{ $label }}</label>
                        <input id="{{ $field }}" name="{{ $field }}" type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/bmp"
                               data-max-width="{{ config("media.image.max_dimensions.$field.0") }}" data-max-height="{{ config("media.image.max_dimensions.$field.1") }}"
                               aria-describedby="{{ $field }}-feedback image-help"
                               class="w-full rounded-xl border border-dashed border-gray-300 px-3 py-2 text-xs text-gray-500 file:me-3 file:rounded-lg file:border-0 file:bg-primary/10 file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-primary">
                        <p id="{{ $field }}-feedback" role="alert" class="mt-1 text-xs text-rose-700">{{ $errors->first($field) }}</p>
                        <figure hidden class="mt-2">
                            <img alt="معاينة {{ $label }}" class="object-cover {{ $field === 'avatar' ? 'size-20 rounded-full' : 'h-20 w-full rounded-xl' }}">
                            <figcaption class="mt-1 text-xs text-emerald-800">معاينة قبل الحفظ</figcaption>
                        </figure>
                    </div>
                @endforeach
            </div>

            <p id="image-help" class="text-xs text-gray-600">حتى {{ $uploadLimit }} ميغابايت لكل صورة. الصيغ المقبولة JPG وPNG وWebP وGIF وBMP.</p>
            <button type="submit" class="rounded-xl bg-primary px-5 py-2.5 text-xs font-bold text-white transition hover:bg-primary-600 disabled:opacity-60">
                حفظ التغييرات
            </button>
        </form>
    </section>

    {{-- تغيير كلمة المرور بأمان مع التشفير --}}
    <section class="mt-5 rounded-3xl border border-gray-100 bg-white p-5 shadow-xs">
        <div class="mb-4 flex items-center gap-2">
            <span class="grid size-8 place-items-center rounded-xl bg-primary/10 text-primary">
                <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                </svg>
            </span>
            <div>
                <h2 class="text-sm font-extrabold text-ink">تغيير كلمة المرور</h2>
                <p class="text-[11px] text-gray-500">احرص على استخدام كلمة مرور قوية لحماية حسابك، مشفرة بأحدث خوارزميات التشفير.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('profile.password') }}" class="space-y-4">
            @csrf
            @method('PUT')

            <div class="grid gap-3 sm:grid-cols-3">
                <div>
                    <label for="current_password" class="mb-1 block text-xs font-semibold text-gray-600">كلمة المرور الحالية <span class="text-red-500">*</span></label>
                    <input id="current_password" name="current_password" type="password" required autocomplete="current-password"
                           class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/15 @error('current_password') border-red-400 bg-red-50/30 @enderror">
                    @error('current_password')
                        <p class="mt-1 text-[11px] text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="new_password" class="mb-1 block text-xs font-semibold text-gray-600">كلمة المرور الجديدة <span class="text-red-500">*</span></label>
                    <input id="new_password" name="password" type="password" required autocomplete="new-password" placeholder="8 خانات على الأقل"
                           class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/15 @error('password') border-red-400 bg-red-50/30 @enderror">
                    @error('password')
                        <p class="mt-1 text-[11px] text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="mb-1 block text-xs font-semibold text-gray-600">تأكيد كلمة المرور <span class="text-red-500">*</span></label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"
                           class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/15">
                </div>
            </div>

            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-ink px-5 py-2.5 text-xs font-bold text-white transition hover:bg-gray-800 active:scale-95">
                <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path d="M5 13l4 4L19 7"/>
                </svg>
                <span>تحديث كلمة المرور</span>
            </button>
        </form>
    </section>

    {{-- طلبات ترقية الحساب والتوثيق --}}
    <section class="mt-5 rounded-3xl border border-gray-100 bg-white p-5 shadow-xs" x-data="{ role: '{{ old('requested_role', 'vendor') }}' }">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-extrabold text-ink">ترقية الحساب وطلبات التوثيق</h2>
                <p class="text-[11px] text-gray-500">قدّم طلباً لفتح متجر، أو الانضمام كمندوب توصيل، أو تسجيل شركة توصيل بعد مراجعة الإدارة.</p>
            </div>
            <button type="button"
                    onclick="window.Livewire?.dispatch('open-support-chat')"
                    class="rounded-xl bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-700 hover:bg-emerald-100">
                مراسلة الإدارة للتحقق
            </button>
        </div>

        @if (isset($roleUpgradeRequests) && $roleUpgradeRequests->isNotEmpty())
            <div class="mb-5 space-y-2">
                @foreach ($roleUpgradeRequests as $req)
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-slate-100 bg-slate-50 px-4 py-3 text-xs">
                        <div>
                            <strong class="text-ink">{{ \App\Models\RoleUpgradeRequest::roleLabels()[$req->requested_role] ?? $req->requested_role }}</strong>
                            <span class="mx-1 text-gray-400">·</span>
                            <span class="text-gray-500">{{ $req->created_at?->diffForHumans() }}</span>
                            @if ($req->admin_notes)
                                <p class="mt-1 text-[11px] text-rose-600">ملاحظة الإدارة: {{ $req->admin_notes }}</p>
                            @endif
                        </div>
                        <span class="rounded-full px-3 py-1 text-[11px] font-bold {{ match($req->status) {
                            'approved' => 'bg-emerald-100 text-emerald-800',
                            'rejected' => 'bg-rose-100 text-rose-700',
                            'under_review' => 'bg-sky-100 text-sky-700',
                            default => 'bg-amber-100 text-amber-800',
                        } }}">
                            {{ \App\Models\RoleUpgradeRequest::statusLabels()[$req->status] ?? $req->status }}
                        </span>
                    </div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('profile.role-requests.store') }}" enctype="multipart/form-data" class="space-y-4">
            @csrf

            <div class="grid gap-3 sm:grid-cols-3">
                <label class="cursor-pointer">
                    <input type="radio" name="requested_role" value="vendor" x-model="role" class="peer sr-only">
                    <span class="block rounded-xl border-2 border-gray-100 px-3 py-2.5 text-center text-xs font-bold peer-checked:border-primary peer-checked:bg-primary/5">بائع / فتح متجر</span>
                </label>
                <label class="cursor-pointer">
                    <input type="radio" name="requested_role" value="delivery" x-model="role" class="peer sr-only">
                    <span class="block rounded-xl border-2 border-gray-100 px-3 py-2.5 text-center text-xs font-bold peer-checked:border-primary peer-checked:bg-primary/5">مندوب توصيل</span>
                </label>
                <label class="cursor-pointer">
                    <input type="radio" name="requested_role" value="delivery_manager" x-model="role" class="peer sr-only">
                    <span class="block rounded-xl border-2 border-gray-100 px-3 py-2.5 text-center text-xs font-bold peer-checked:border-primary peer-checked:bg-primary/5">مدير شركة توصيل</span>
                </label>
            </div>

            <div class="grid gap-3 sm:grid-cols-2" x-show="role === 'vendor'">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-600">اسم المتجر</label>
                    <input name="store_name" value="{{ old('store_name') }}" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-600">نوع المتجر</label>
                    <select name="store_type" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm">
                        <option value="">اختر النوع…</option>
                        @foreach ($storeTypes as $val => $lbl)
                            <option value="{{ $val }}">{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div x-show="role === 'delivery_manager'">
                <label class="mb-1 block text-xs font-semibold text-gray-600">اسم شركة التوصيل</label>
                <input name="company_name" value="{{ old('company_name') }}" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm">
            </div>

            <div x-show="role === 'delivery'">
                <label class="mb-1 block text-xs font-semibold text-gray-600">شركة التوصيل (اختياري)</label>
                <select name="company_id" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm">
                    <option value="">مستقل (بدون شركة)</option>
                    @foreach ($companies as $company)
                        <option value="{{ $company->id }}">{{ $company->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-600">وثيقة التحقق / الهوية (اختياري)</label>
                    <input type="file" name="identity_document" accept="image/*,.pdf" class="w-full rounded-xl border border-dashed border-gray-300 px-3 py-2 text-xs">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-600">ملاحظات إضافية</label>
                    <input name="notes" value="{{ old('notes') }}" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm" placeholder="أي تفاصيل تساعد في التحقق">
                </div>
            </div>

            <button type="submit" class="rounded-xl bg-primary px-5 py-2.5 text-xs font-bold text-white transition hover:bg-primary-600">
                إرسال طلب الترقية للمراجعة
            </button>
        </form>
    </section>

@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const edit = document.getElementById('profile-edit');
            const limit = Number(edit.dataset.uploadLimit);
            edit.querySelectorAll('[data-image-field]').forEach(field => {
                const input = field.querySelector('input');
                const feedback = field.querySelector('[role="alert"]');
                const preview = field.querySelector('figure');
                const image = preview.querySelector('img');
                input.addEventListener('change', () => {
                    const file = input.files[0];
                    if (image.src) URL.revokeObjectURL(image.src);
                    image.removeAttribute('src');
                    preview.hidden = true;
                    let error = '';
                    if (file && file.size > limit * 1024 * 1024) {
                        error = `اختر صورة بحجم لا يتجاوز ${limit} ميغابايت.`;
                    } else if (file?.type && !input.accept.split(',').includes(file.type)) {
                        error = 'صيغة الصورة غير مدعومة. اختر إحدى الصيغ المذكورة أدناه.';
                    }
                    feedback.textContent = error;
                    input.setCustomValidity(error);
                    if (!file || error) return;
                    image.src = URL.createObjectURL(file);
                    preview.hidden = false;
                });
            });

            const save = edit.querySelector('[type="submit"]');
            async function prepareProfileImage(file, input) {
                const bitmap = await createImageBitmap(file);
                try {
                    const scale = Math.min(1, Number(input.dataset.maxWidth) / bitmap.width, Number(input.dataset.maxHeight) / bitmap.height);
                    const canvas = document.createElement('canvas');
                    canvas.width = Math.max(1, Math.round(bitmap.width * scale));
                    canvas.height = Math.max(1, Math.round(bitmap.height * scale));
                    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', 0.82));
                    if (!blob || blob.type !== 'image/webp') throw new Error('WebP unavailable');
                    return new File([blob], `${input.name}.webp`, { type: 'image/webp' });
                } finally {
                    bitmap.close();
                }
            }

            edit.addEventListener('submit', async event => {
                save.disabled = true;
                save.textContent = 'جارٍ حفظ التغييرات…';
                const inputs = [...edit.querySelectorAll('[data-image-field] input')].filter(input => input.files.length);
                if (!inputs.length) return;
                event.preventDefault();
                inputs.forEach(input => input.disabled = true);
                let current;
                try {
                    const prepared = [];
                    for (const input of inputs) {
                        current = input;
                        prepared.push(await prepareProfileImage(input.files[0], input));
                    }
                    inputs.forEach((input, index) => {
                        const transfer = new DataTransfer();
                        transfer.items.add(prepared[index]);
                        input.files = transfer.files;
                        input.disabled = false;
                    });
                    HTMLFormElement.prototype.submit.call(edit);
                } catch (error) {
                    inputs.forEach(input => input.disabled = false);
                    if (current) current.closest('[data-image-field]').querySelector('[role="alert"]').textContent = 'تعذّر تجهيز الصورة في المتصفح. جرّب صورة أصغر أو متصفحًا حديثًا.';
                    save.disabled = false;
                    save.textContent = 'حفظ التغييرات';
                }
            });
            window.addEventListener('pageshow', () => {
                save.disabled = false;
                save.textContent = 'حفظ التغييرات';
            });

            const areas = @json($regions->mapWithKeys(fn ($region) => [$region->id => $region->children->map(fn ($child) => ['id' => $child->id, 'name' => $child->name])]));

            document.querySelectorAll('[data-zone]').forEach((zone) => {
                const form = zone.closest('form');
                const area = form?.querySelector('[data-area]');
                if (!area) return;

                const fill = () => {
                    const selected = area.dataset.selected;
                    const list = areas[zone.value] || [];
                    area.innerHTML = '<option value="">اختر الحي…</option>';
                    list.forEach((item) => {
                        const opt = document.createElement('option');
                        opt.value = item.id;
                        opt.textContent = item.name;
                        if (selected && String(item.id) === String(selected)) opt.selected = true;
                        area.appendChild(opt);
                    });
                };

                zone.addEventListener('change', () => {
                    area.dataset.selected = '';
                    fill();
                });

                fill();
            });
        });
    </script>
@endpush
