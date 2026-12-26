<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <script>
        try {
            const mode = localStorage.getItem('souq-theme');
            document.documentElement.classList.toggle('dark', mode ? mode === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches);
        } catch {}
    </script>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.web-app')

    <title>@yield('title', 'سوق غزة') — سوق غزة</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&family=Tajawal:wght@500;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gray-50 text-ink antialiased">

    {{-- الشريط العلوي --}}
    <header class="navbar" data-server-time="{{ now()->timestamp }}">
        <div class="nav-inner">
            <div class="nav-start">
                <button type="button" data-menu-toggle class="menu-btn" aria-label="القائمة">
                    <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/>
                    </svg>
                </button>

                <div class="brand">
                    <a href="{{ auth()->check() ? route('profile.show') : route('login') }}" class="brand-mark" aria-label="حسابي">
                        @if (auth()->check() && auth()->user()->avatar)
                            <img src="{{ Storage::disk('public')->url(auth()->user()->avatar) }}" alt="{{ auth()->user()->name }}">
                        @elseif (auth()->check())
                            {{ mb_substr(auth()->user()->name, 0, 1) }}
                        @else
                            س
                        @endif
                    </a>
                    <a href="{{ route('home') }}" class="brand-text">سوق غزة</a>
                </div>
            </div>

            <form action="{{ route('home') }}" method="GET" class="search-box">
                <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>
                </svg>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="ابحث عن منتج، متجر أو تصنيف...">
                <button type="submit" aria-label="بحث">
                    <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>
                    </svg>
                </button>
            </form>

            <div class="nav-actions">
                @auth
                    <a href="{{ route('favorites.index') }}" class="nav-action nav-favorites">
                        <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path d="M20.8 4.7a5.5 5.5 0 0 0-7.8 0L12 5.8l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.5a5.5 5.5 0 0 0 0-7.8Z"/>
                        </svg>
                        <span>المفضلة</span>
                    </a>
                @else
                    <a href="{{ route('login') }}" class="nav-action">
                        <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <circle cx="12" cy="8" r="4"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/>
                        </svg>
                        <span>تسجيل الدخول</span>
                    </a>
                @endauth

                @auth
                    <form method="POST" action="{{ route('logout') }}" class="logout-form">
                        @csrf
                        <button type="submit" class="nav-action">
                            <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 17l-5-5 5-5"/><path d="M5 12h11"/>
                            </svg>
                            <span>خروج</span>
                        </button>
                    </form>
                @endauth

                <button type="button" data-sound-toggle class="nav-action sound-toggle-btn" aria-label="تبديل المؤثرات الصوتية" title="كتم/تفعيل المؤثرات الصوتية">
                    <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" class="sound-on-icon">
                        <polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon>
                        <path d="M19.07 4.93a10 10 0 0 1 0 14.14M15.54 8.46a5 5 0 0 1 0 7.07"></path>
                    </svg>
                    <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" class="sound-off-icon hidden">
                        <polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon>
                        <line x1="23" y1="9" x2="17" y2="15"></line>
                        <line x1="17" y1="9" x2="23" y2="15"></line>
                    </svg>
                    <span class="sr-only">المؤثرات</span>
                </button>

                <a href="{{ auth()->check() ? route('cart.index') : route('login') }}" class="nav-action cart-action" data-cart-link>
                    <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path d="M5 8h14l-1 13H6L5 8Z"/><path d="M9 9V6a3 3 0 0 1 6 0v3"/>
                    </svg>
                    <span>السلة</span>
                    @auth
                        @php
                            $cartCount = auth()->user()->cart?->items()->sum('quantity') ?? 0;
                        @endphp
                        @if ($cartCount > 0)
                            <b>{{ $cartCount }}</b>
                        @endif
                    @endauth
                </a>

                @auth
                    @php
                        $unreadChatCount = \App\Models\Message::query()
                            ->whereNull('read_at')
                            ->where('sender_id', '!=', auth()->id())
                            ->whereHas('conversation', fn ($q) => $q->forUser(auth()->user()))
                            ->count();
                    @endphp
                    <button type="button" onclick="window.Livewire?.dispatch('open-chat-widget')" class="nav-action nav-chat-btn" aria-label="المحادثات">
                        <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                        </svg>
                        <span>المحادثات</span><b hidden data-chat-badge aria-live="polite"></b>
                        @if ($unreadChatCount > 0)
                            <b>{{ $unreadChatCount > 99 ? '99+' : $unreadChatCount }}</b>
                        @endif
                    </button>
                @endauth
                <button type="button" class="menu-btn theme-switch" data-theme-switch aria-label="الوضع الليلي" title="تبديل المظهر">
                    <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path class="moon" d="M21 13A9 9 0 0 1 11 3a9 9 0 1 0 10 10Z"/>
                        <g class="sun"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/></g>
                    </svg>
                </button>
            </div>

            <form action="{{ route('home') }}" method="GET" class="search-box mobile-search">
                <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>
                </svg>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="ابحث في سوق غزة...">
                <button type="submit" aria-label="بحث">
                    <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>
                    </svg>
                </button>
            </form>
        </div>
    </header>

    @if (session('status') || session('error'))
        <div id="flash-toast"
             role="status"
             class="fixed left-1/2 top-4 z-[9999] flex w-[min(92vw,440px)] -translate-x-1/2 items-center justify-between gap-3 rounded-2xl border px-4 py-3 text-xs font-bold shadow-xl backdrop-blur-md transition-all duration-300 {{ session('error') ? 'border-rose-200 bg-rose-600 text-white' : 'border-emerald-200 bg-emerald-800 text-white' }}">
            <span>{{ session('error') ?? session('status') }}</span>
            <button type="button"
                    onclick="document.getElementById('flash-toast')?.remove()"
                    class="grid size-6 shrink-0 place-items-center rounded-lg bg-white/15 text-xs text-white hover:bg-white/25"
                    aria-label="إغلاق">✕</button>
        </div>
        <script>
            setTimeout(() => {
                const toast = document.getElementById('flash-toast');
                if (!toast) return;
                toast.style.opacity = '0';
                toast.style.transform = 'translate(-50%, -12px)';
                setTimeout(() => toast.remove(), 300);
            }, 4500);
        </script>
    @endif

    <main class="mx-auto max-w-7xl px-4 py-6 pb-24 lg:pb-10">
        @yield('content')
    </main>

    <footer class="hidden border-t border-gray-100 bg-white py-6 text-center text-xs text-gray-400 lg:block">
        سوق غزة — منصة تجارة إلكترونية متعددة البائعين · مشروع تخرج
    </footer>

    {{-- إشعار: أنت تتصفح السوق كزبون --}}
    @php
        $toastUser = auth()->user();
        $toastPanelUrl = $toastUser ? \App\Support\RoleHome::url($toastUser) : null;
        $toastPanelLabel = match (true) {
            (bool) $toastUser?->hasRole('admin') => 'لوحة الأدمن',
            (bool) $toastUser?->hasRole('vendor') => 'لوحة البائع',
            $toastUser?->deliveryProfile?->type === 'manager' => 'لوحة الشركة',
            (bool) $toastUser?->hasRole('delivery') => 'لوحة التوصيل',
            default => 'لوحتي',
        };
        $refererPath = parse_url((string) request()->headers->get('referer', ''), PHP_URL_PATH) ?: '';
        $cameFromPanel = (bool) preg_match('#^/(admin|vendor|delivery|company|account)(/|$)#', $refererPath);

        $showRoleToast = $toastUser
            && $toastUser->hasAnyRole(['vendor', 'admin', 'delivery'])
            && ! request()->is('admin*', 'vendor*', 'delivery*', 'company*')
            && $cameFromPanel;
    @endphp

    @if ($showRoleToast)
        <div id="role-toast"
             class="fixed inset-x-4 bottom-24 z-50 translate-y-3 opacity-0 transition duration-300 lg:inset-x-auto lg:bottom-6 lg:end-6 lg:w-96">
            <div class="flex items-start gap-3 rounded-2xl border border-primary/20 bg-white p-4 shadow-xl shadow-black/5">
                <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 0 0-16.536-1.84M7.5 14.25 5.106 5.272"/>
                    </svg>
                </span>

                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-ink">أنت تتصفّح السوق كزبون</p>
                    <p class="mt-0.5 text-[11px] leading-5 text-gray-500">
                        يمكنك الشراء من أي متجر، ولوحتك في انتظارك.
                    </p>

                    <a href="{{ $toastPanelUrl }}"
                       class="mt-2.5 inline-block rounded-lg bg-primary px-3 py-1.5 text-[11px] font-bold text-white transition hover:bg-primary-600">
                        العودة إلى {{ $toastPanelLabel }}
                    </a>
                </div>

                <button type="button" data-toast-close
                        class="grid size-7 shrink-0 place-items-center rounded-lg text-gray-400 transition hover:bg-gray-50 hover:text-gray-600">
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>
    @endif

    {{-- القائمة الجانبية السلسة --}}
    <div id="side-menu" class="pointer-events-none fixed inset-0 z-50">
        <div class="side-menu-backdrop fixed inset-0 bg-black/50 backdrop-blur-sm opacity-0 transition-opacity duration-300 ease-out" data-menu-close></div>

        <aside class="side-menu-panel fixed inset-y-0 start-0 z-10 flex w-80 max-w-[85vw] flex-col bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-gray-100 px-4 py-4">
                <span class="text-sm font-extrabold">القائمة</span>
                <button type="button" data-menu-close class="grid size-8 place-items-center rounded-lg text-gray-400 hover:bg-gray-50 hover:text-gray-600">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <nav class="flex-1 overflow-y-auto p-3">
                @auth
                    <div class="mb-3 flex items-center gap-3 rounded-2xl bg-gray-50 p-3">
                        <span class="grid size-10 place-items-center overflow-hidden rounded-full bg-primary text-sm font-bold text-white"
                              @if (auth()->user()->avatar) data-avatar="{{ Storage::disk('public')->url(auth()->user()->avatar) }}" @endif>
                            @if (auth()->user()->avatar)
                                <img src="{{ Storage::disk('public')->url(auth()->user()->avatar) }}" alt="" class="size-full object-cover">
                            @else
                                {{ mb_substr(auth()->user()->name, 0, 1) }}
                            @endif
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-xs font-bold">{{ auth()->user()->name }}</p>
                            <a href="{{ route('profile.show') }}" class="text-[10px] text-primary hover:underline">عرض الحساب</a>
                        </div>
                    </div>
                @endauth

                <a href="{{ route('home') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                    <span class="text-base">🏠</span> الرئيسية
                </a>
                <a href="{{ route('stores.index') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                    <span class="text-base">🏬</span> المتاجر
                </a>

                @auth
                    @php
                        $pendingBills = auth()->user()->orders()->awaitingPayment()->count();
                    @endphp
                    <a href="{{ route('orders.bills') }}" data-bills-url="{{ route('orders.bills.count') }}"
                       class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Zm3 5h6m-6 4h6"/>
                        </svg>
                        <span class="flex-1">فواتيري</span>
                        <b data-bills-badge @if(!$pendingBills) hidden @endif class="rounded-full bg-red-700 px-2 py-0.5 text-xs text-white"
                           aria-live="polite" aria-label="{{ $pendingBills }} فاتورة بانتظار الدفع">{{ $pendingBills > 99 ? '99+' : $pendingBills }}</b>
                    </a>
                    <a href="{{ route('orders.index') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        <span class="text-base">🧾</span> طلباتي
                    </a>

                    @php
                        $menuDelivery = auth()->user()->deliveryProfile;
                        $menuVendor = auth()->user()->vendorProfile;
                    @endphp

                    @if ($menuVendor)
                        @php
                            $vendorPending = auth()->user()->vendorOrders()->where('status', \App\Models\Order::STATUS_PENDING_CONFIRMATION)->count();
                        @endphp
                        <a href="{{ route('filament.vendor.resources.orders.index') }}"
                           class="flex items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                            <span class="flex items-center gap-3"><span class="text-base">🏪</span> طلبات متجري</span>
                            @if ($vendorPending > 0)
                                <span class="rounded-full bg-primary px-2 py-0.5 text-[10px] font-bold text-white">{{ $vendorPending }}</span>
                            @endif
                        </a>
                    @endif

                    @if ($menuDelivery?->is_active && $menuDelivery->type === 'manager' && auth()->user()->hasRole('delivery_manager'))
                        @php
                            $companyPending = \App\Models\Order::where('delivery_company_id', $menuDelivery->company_id)->whereNull('delivery_user_id')->count();
                        @endphp
                        <a href="{{ route('filament.company.resources.orders.index') }}"
                           class="flex items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                            <span class="flex items-center gap-3"><span class="text-base">🏢</span> التوصيلات</span>
                            @if ($companyPending > 0)
                                <span class="rounded-full bg-amber-500 px-2 py-0.5 text-[10px] font-bold text-white">{{ $companyPending }}</span>
                            @endif
                        </a>
                    @endif

                    @if ($menuDelivery?->is_active && auth()->user()->hasRole('delivery'))
                        @php
                            $driverActive = \App\Models\Order::where('delivery_user_id', auth()->id())
                                ->whereIn('status', [
                                    \App\Models\Order::STATUS_READY_FOR_PICKUP,
                                    \App\Models\Order::STATUS_ASSIGNED,
                                    \App\Models\Order::STATUS_OUT_FOR_DELIVERY,
                                ])
                                ->count();
                        @endphp
                        <a href="{{ route('filament.delivery.resources.orders.index') }}"
                           class="flex items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                            <span class="flex items-center gap-3"><span class="text-base">🚚</span> توصيلاتي (مندوب التوصيل)</span>
                            @if ($driverActive > 0)
                                <span class="rounded-full bg-primary px-2 py-0.5 text-[10px] font-bold text-white">{{ $driverActive }}</span>
                            @endif
                        </a>
                    @endif

                    <a href="{{ route('favorites.index') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        <span class="text-base">♥</span> المفضلة
                    </a>
                    <a href="{{ route('cart.index') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        <span class="text-base">🛒</span> السلة
                    </a>
                    <a href="{{ route('profile.show') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        <span class="text-base">👤</span> حسابي
                    </a>

                    @if (in_array(\App\Support\RoleHome::url(auth()->user()), ['/admin', '/vendor', '/delivery', '/company'], true))
                        <a href="{{ \App\Support\RoleHome::url(auth()->user()) }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-primary hover:bg-primary/5">
                            <span class="text-base">⚙️</span> لوحة التحكم
                        </a>
                    @endif
                @else
                    <a href="{{ route('login') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        <span class="text-base">🛒</span> السلة
                    </a>
                    <a href="{{ route('login') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        <span class="text-base">🔑</span> تسجيل الدخول
                    </a>
                    <a href="{{ route('register') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        <span class="text-base">✨</span> حساب جديد
                    </a>
                @endauth

                <button type="button" data-sound-toggle class="mt-2 flex w-full items-center gap-3 rounded-xl border-t border-gray-100 px-3 py-2.5 pt-3 text-right text-sm font-semibold text-gray-700 hover:bg-gray-50">
                    <span class="text-base">🔊</span>
                    <span>المؤثرات الصوتية</span>
                </button>
            </nav>

            @auth
                <form method="POST" action="{{ route('logout') }}" class="border-t border-gray-100 p-3">
                    @csrf
                    <button type="submit" class="w-full rounded-xl border border-gray-200 py-2.5 text-xs font-semibold text-gray-600 hover:border-red-200 hover:text-red-600">
                        تسجيل الخروج
                    </button>
                </form>
            @endauth
        </aside>
    </div>

    {{-- تكبير الصورة الشخصية --}}
    <div id="avatar-lightbox" style="display:none" class="fixed inset-0 z-[60] items-center justify-center bg-black/70 p-6 backdrop-blur-sm">
        <button type="button" data-lightbox-close
                class="absolute end-5 top-5 grid size-10 place-items-center rounded-full bg-white/10 text-white transition hover:bg-white/20">
            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
            </svg>
        </button>
        <img data-lightbox-image alt="" class="max-h-[80vh] max-w-[90vw] rounded-full border-4 border-white/20 object-cover shadow-2xl">
    </div>

    {{-- نافذة معاينة المنتج --}}
    <dialog id="product-modal" aria-labelledby="product-modal-name" class="fixed inset-0 m-auto h-fit max-h-[92vh] w-[min(94vw,880px)] overflow-y-auto rounded-3xl border-0 bg-transparent p-0 backdrop:bg-black/60 backdrop:backdrop-blur-sm">
        <div class="relative overflow-hidden bg-white">
            <div class="sheet-grip" data-sheet-grip aria-hidden="true"></div>
            <button type="button" data-modal-close aria-label="إغلاق المعاينة"
                    class="absolute end-3 top-3 z-10 grid size-9 place-items-center rounded-full bg-white/90 text-gray-600 shadow-sm transition hover:bg-white hover:text-ink">
                <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                </svg>
            </button>

            <div class="grid sm:grid-cols-2">
                <div class="relative aspect-square bg-gradient-to-br from-primary-50 to-secondary-50">
                    <img data-modal-image alt="" class="hidden size-full object-cover">
                    <span data-modal-placeholder class="grid size-full place-items-center text-6xl font-extrabold text-primary/30"></span>
                </div>

                <div class="flex flex-col gap-3 p-5 sm:p-6">
                    <a data-modal-store-link href="#" class="hidden w-fit rounded-lg bg-primary/10 px-2.5 py-1 text-[11px] font-bold text-primary">زيارة المتجر ←</a>

                    <h2 id="product-modal-name" data-modal-name class="text-xl font-extrabold text-ink"></h2>
                    <p data-modal-store class="text-xs text-gray-500"></p>

                    <div class="flex items-baseline gap-2">
                        <span data-modal-price class="text-lg font-extrabold text-primary"></span>
                        <span data-modal-compare class="hidden text-sm text-gray-400 line-through"></span>
                        <span data-modal-discount class="hidden rounded-lg bg-red-500 px-2 py-0.5 text-[10px] font-bold text-white"></span>
                    </div>

                    <p data-modal-description class="text-sm leading-6 text-gray-600"></p>

                    <p data-modal-error role="alert" class="hidden text-sm text-red-700"></p>
                    <form data-modal-form method="POST" class="mt-auto hidden">
                        @csrf
                        <button type="submit" class="w-full rounded-xl bg-primary py-3 text-sm font-bold text-white transition hover:bg-primary-600">
                            أضف إلى السلة
                        </button>
                    </form>

                    <div data-modal-guest class="mt-auto hidden">
                        <a href="{{ route('login') }}" class="block rounded-xl bg-primary py-3 text-center text-sm font-bold text-white transition hover:bg-primary-600">
                            سجّل الدخول للشراء
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </dialog>

    {{-- شريط سفلي للموبايل --}}
    <nav class="mobile-nav" aria-label="التنقل الرئيسي">
        <a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'active' : '' }}">
            <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="m3 11 9-8 9 8"/><path d="M5 10v11h14V10M9 21v-6h6v6"/></svg>
            <span>الرئيسية</span>
        </a>
        <a href="{{ route('stores.index') }}" class="{{ request()->routeIs('stores.*') ? 'active' : '' }}">
            <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M4 10v11h16V10M3 4h18l-2 6H5L3 4Z"/><path d="M8 21v-6h8v6"/></svg>
            <span>المتاجر</span>
        </a>
        <a href="{{ auth()->check() ? route('cart.index') : route('login') }}" data-cart-link class="{{ request()->routeIs('cart.*', 'checkout.*') ? 'active' : '' }}">
            <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M5 8h14l-1 13H6L5 8Z"/><path d="M9 9V6a3 3 0 0 1 6 0v3"/></svg>
            <span>السلة</span>
            @if (($cartCount ?? 0) > 0)
                <b>{{ $cartCount }}</b>
            @endif
        </a>
        <a href="{{ auth()->check() ? route('favorites.index') : route('login') }}" class="{{ request()->routeIs('favorites.*') ? 'active' : '' }}">
            <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M20.8 4.7a5.5 5.5 0 0 0-7.8 0L12 5.8l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.5a5.5 5.5 0 0 0 0-7.8Z"/></svg>
            <span>المفضلة</span>
        </a>
        @auth
            <button type="button" onclick="window.Livewire?.dispatch('open-chat-widget')">
                <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                <span>المحادثات</span><b hidden data-chat-badge aria-live="polite"></b>
            </button>
        @endauth
        <a href="{{ auth()->check() ? route('profile.show') : route('login') }}" class="{{ request()->routeIs('profile.*') ? 'active' : '' }}">
            <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="4"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/></svg>
            <span>حسابي</span>
        </a>
    </nav>

    @auth
        @livewire('chat-widget')
        @include('partials.order-alerts')
    @endauth

    {{-- تنبيه صغير (إضافة للسلة بدون إعادة تحميل) --}}
    <div id="mini-toast" role="status" style="position:fixed;z-index:90;bottom:26px;left:50%;transform:translate(-50%,20px);opacity:0;pointer-events:none;transition:.25s;background:#043b2d;color:#fff;padding:11px 18px;border-radius:13px;font-size:12px;font-weight:700;box-shadow:0 12px 30px rgba(4,59,45,.25);max-width:90vw;text-align:center"></div>

    <script>
        (function () {
            const token = document.querySelector('meta[name="csrf-token"]')?.content;
            const toastEl = document.getElementById('mini-toast');
            let toastTimer = null;

            function showToast(message, isError) {
                if (!toastEl || !message) return;
                toastEl.textContent = message;
                toastEl.style.background = isError ? '#b3261e' : '#043b2d';
                toastEl.style.opacity = '1';
                toastEl.style.transform = 'translate(-50%, 0)';
                clearTimeout(toastTimer);
                toastTimer = setTimeout(() => {
                    toastEl.style.opacity = '0';
                    toastEl.style.transform = 'translate(-50%, 20px)';
                }, 2600);
            }

            function flyToCart(from) {
                if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
                const cart = document.querySelector(matchMedia('(max-width: 640px)').matches ? '.mobile-nav [data-cart-link]' : '.cart-action');
                if (!cart || !from) return;

                const a = from.getBoundingClientRect();
                const b = cart.getBoundingClientRect();
                const dot = document.createElement('span');
                dot.style.cssText = 'position:fixed;z-index:95;width:14px;height:14px;border-radius:50%;background:#065f46;box-shadow:0 0 0 5px rgba(6,95,70,.16);pointer-events:none;transition:left .55s cubic-bezier(.22,1,.36,1),top .55s cubic-bezier(.22,1,.36,1),opacity .55s,transform .55s;'
                    + 'left:' + (a.left + a.width / 2 - 7) + 'px;top:' + (a.top + a.height / 2 - 7) + 'px;';

                document.body.appendChild(dot);
                requestAnimationFrame(() => {
                    dot.style.left = (b.left + b.width / 2 - 7) + 'px';
                    dot.style.top = (b.top + b.height / 2 - 7) + 'px';
                    dot.style.opacity = '0.15';
                    dot.style.transform = 'scale(.4)';
                });
                setTimeout(() => dot.remove(), 650);

                cart.classList.remove('cart-bump');
                void cart.offsetWidth;
                cart.classList.add('cart-bump');
                setTimeout(() => cart.classList.remove('cart-bump'), 500);
            }

            window.updateCartBadge = (count) => {
                document.querySelectorAll('[data-cart-link]').forEach(link => {
                    let badge = link.querySelector('b');
                    if (count < 1) {
                        badge?.remove();
                        return;
                    }
                    if (!badge) badge = link.appendChild(document.createElement('b'));
                    badge.textContent = count;
                });
            };

            // إضافة للسلة عبر AJAX: بلا إعادة تحميل وبلا فقدان مكان التمرير
            document.addEventListener('submit', function (event) {
                const form = event.target.closest('form[action*="cart/add"]');
                if (!form || form.dataset.noAjax) return;

                event.preventDefault();

                const button = form.querySelector('button[type="submit"]');
                if (button) button.disabled = true;

                fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': token,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: new FormData(form),
                })
                    .then(async (response) => ({ status: response.status, data: await response.json().catch(() => ({})) }))
                    .then(({ status, data }) => {
                        if (status >= 200 && status < 300 && data.ok) {
                            window.updateCartBadge(data.count || 0);
                            flyToCart(button);
                            form.closest('dialog')?.close();
                            showToast(data.message || 'أُضيف إلى السلة');
                            window.SouqAudio?.playCartSound();

                            if (button) {
                                button.classList.add('added');
                                setTimeout(() => button.classList.remove('added'), 1400);
                            }
                        } else {
                            const error = form.closest('dialog')?.querySelector('[data-modal-error]');
                            if (error) {
                                error.textContent = data.message || 'تعذّرت الإضافة';
                                error.classList.remove('hidden');
                            } else {
                                showToast(data.message || 'تعذّرت الإضافة', true);
                            }
                        }
                    })
                    .catch(() => {
                        // في حال فشل الشبكة: أرسل النموذج بالطريقة التقليدية
                        form.dataset.noAjax = '1';
                        form.submit();
                    })
                    .finally(() => {
                        if (button) button.disabled = false;
                    });
            }, true);

            // إضافة/إزالة منتج من المفضلة بدون إعادة تحميل
            document.addEventListener('submit', function (event) {
                const form = event.target.closest('form[action*="/favorites/"]');
                if (!form || form.dataset.noAjax || form.hasAttribute('data-favorite-form')) return;

                event.preventDefault();

                const button = form.querySelector('button');
                if (button) button.disabled = true;

                fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': token,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: new FormData(form),
                })
                    .then(async (response) => ({ status: response.status, data: await response.json().catch(() => ({})) }))
                    .then(({ status, data }) => {
                        if (status >= 200 && status < 300 && data.ok && button) {
                            button.classList.toggle('is-fav', data.favorited);
                            const svg = button.querySelector('svg');
                            if (svg) svg.setAttribute('fill', data.favorited ? 'currentColor' : 'none');

                            button.classList.remove('heart-pop');
                            void button.offsetWidth;
                            button.classList.add('heart-pop');
                            setTimeout(() => button.classList.remove('heart-pop'), 450);

                            showToast(data.message || (data.favorited ? 'أُضيف إلى المفضلة' : 'أُزيل من المفضلة'));
                            if (data.favorited) {
                                window.SouqAudio?.playRatingSound();
                            }
                        } else {
                            showToast(data.message || 'تعذّر تحديث المفضلة', true);
                        }
                    })
                    .catch(() => {
                        form.dataset.noAjax = '1';
                        form.submit();
                    })
                    .finally(() => {
                        if (button) button.disabled = false;
                    });
            }, true);
        })();
    </script>


    {{-- UI/UX: ظهور تدريجي، عدّاد أرقام، توهج البطاقات --}}
    <script>
        (function () {
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const main = document.querySelector('main');
            if (main) main.classList.add('page-in');

            const targets = Array.from(document.querySelectorAll('.reveal, [data-stagger]'));

            if (reduceMotion) {
                targets.forEach((el) => el.classList.add('is-visible'));
            } else {
                targets.forEach((el) => {
                    if (el.hasAttribute('data-stagger')) {
                        Array.from(el.children).forEach((child, index) => {
                            child.style.transitionDelay = (index * 70) + 'ms';
                        });
                    }
                });

                const observer = new IntersectionObserver((entries) => {
                    entries.forEach((entry) => {
                        if (!entry.isIntersecting) return;
                        entry.target.classList.add('is-visible');
                        observer.unobserve(entry.target);
                    });
                }, { threshold: 0.12, rootMargin: '0px 0px -36px 0px' });

                targets.forEach((el) => observer.observe(el));
            }

            // عدّاد تصاعدي للأرقام
            document.querySelectorAll('[data-count]').forEach((el) => {
                const target = parseInt(el.getAttribute('data-count'), 10);
                if (!target || target < 1) { el.textContent = target || 0; return; }
                if (reduceMotion) { el.textContent = target; return; }

                let current = 0;
                const step = Math.max(1, Math.round(target / 28));
                const tick = () => {
                    current = Math.min(target, current + step);
                    el.textContent = current;
                    if (current < target) requestAnimationFrame(tick);
                };
                requestAnimationFrame(tick);
            });

            // توهج يتبع المؤشر داخل كروت المنتجات
            document.querySelectorAll('.product-card').forEach((card) => {
                card.addEventListener('pointermove', (event) => {
                    const rect = card.getBoundingClientRect();
                    card.style.setProperty('--mx', (event.clientX - rect.left) + 'px');
                    card.style.setProperty('--my', (event.clientY - rect.top) + 'px');
                }, { passive: true });
            });
        })();
    </script>
    @stack('scripts')
</body>
</html>
