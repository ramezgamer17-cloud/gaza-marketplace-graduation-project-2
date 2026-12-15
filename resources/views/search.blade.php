@extends('layouts.app')

@section('title', $term ? 'نتائج البحث عن: ' . $term : 'البحث في السوق')

@section('content')
    <div class="shell" style="padding-top: 12px;">
        {{-- رأس صفحة البحث --}}
        <div class="mb-8 rounded-3xl bg-gradient-to-br from-emerald-800 via-primary-700 to-teal-900 p-6 text-white shadow-xl md:p-10">
            <div class="max-w-2xl">
                <span class="inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-1 text-xs font-bold text-mint backdrop-blur-md">
                    <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>
                    </svg>
                    محرك بحث سوق غزة
                </span>

                <h1 class="mt-3 text-2xl font-extrabold sm:text-3xl">
                    @if ($term)
                        نتائج البحث عن: <span class="text-mint font-black">"{{ $term }}"</span>
                    @else
                        استكشف المنتجات والمتاجر في غزة
                    @endif
                </h1>

                <p class="mt-2 text-xs text-white/80 sm:text-sm">
                    وجدنا {{ $products->total() }} منتج @if($stores->isNotEmpty()) و {{ $stores->count() }} متجر @endif
                </p>

                {{-- نموذج البحث داخل الصفحة --}}
                <form action="{{ route('search') }}" method="GET" class="mt-6 flex items-center gap-2 rounded-2xl bg-white p-1.5 shadow-lg">
                    <div class="flex flex-1 items-center gap-2 px-3">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" class="text-gray-400">
                            <circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>
                        </svg>
                        <input type="search" name="q" value="{{ $term }}" placeholder="ابحث باسم المنتج، المتجر، أو الصنف..."
                               class="w-full border-0 bg-transparent text-sm text-ink outline-none placeholder:text-gray-400">
                    </div>

                    @if ($categoryFilter)
                        <input type="hidden" name="category" value="{{ $categoryFilter }}">
                    @endif

                    <button type="submit" class="rounded-xl bg-primary px-5 py-2.5 text-xs font-bold text-white transition hover:bg-primary-600">
                        بحث
                    </button>
                </form>
            </div>
        </div>

        {{-- المتاجر المطابقة للبحث إن وجدت --}}
        @if ($stores->isNotEmpty())
            <section class="mb-10">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-lg font-extrabold text-ink">متاجر مطابقة ({{ $stores->count() }})</h2>
                    <a href="{{ route('stores.index') }}" class="text-xs font-bold text-primary hover:underline">عرض كل المتاجر</a>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($stores as $store)
                        <a href="{{ route('stores.show', $store) }}" class="flex items-center gap-4 rounded-2xl border border-gray-100 bg-white p-4 shadow-sm transition hover:border-mint hover:shadow-md">
                            <span class="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-full bg-primary/10 text-xl font-bold text-primary">
                                @if ($store->logo)
                                    <img src="{{ Storage::disk('public')->url($store->logo) }}" alt="{{ $store->store_name }}" class="size-full object-cover">
                                @elseif ($store->cover)
                                    <img src="{{ Storage::disk('public')->url($store->cover) }}" alt="{{ $store->store_name }}" class="size-full object-cover">
                                @else
                                    {{ mb_substr($store->store_name, 0, 1) }}
                                @endif
                            </span>

                            <div class="min-w-0 flex-1">
                                <h3 class="truncate text-sm font-extrabold text-ink">{{ $store->store_name }}</h3>
                                <p class="mt-0.5 truncate text-xs text-gray-500">{{ $store->description ?: ($store->zone?->name ?? 'متجر نشط') }}</p>
                                <span class="mt-1 inline-block text-[11px] font-bold text-primary">
                                    ★ {{ $store->user?->products_count ?? 0 }} منتج متوفر
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- المستخدمون المطابقون للبحث --}}
        @if (isset($users) && $users->isNotEmpty())
            <section class="mb-10">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-lg font-extrabold text-ink">مستخدمون مطابقون ({{ $users->count() }})</h2>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($users as $matchedUser)
                        <a href="{{ route('users.show', $matchedUser) }}" class="flex items-center gap-4 rounded-2xl border border-gray-100 bg-white p-4 shadow-sm transition hover:border-mint hover:shadow-md">
                            <span class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-full bg-emerald-700 text-base font-bold text-white">
                                @if ($matchedUser->avatar)
                                    <img src="{{ Storage::disk('public')->url($matchedUser->avatar) }}" alt="{{ $matchedUser->name }}" class="size-full object-cover">
                                @else
                                    {{ mb_substr($matchedUser->name, 0, 1) }}
                                @endif
                            </span>

                            <div class="min-w-0 flex-1">
                                <h3 class="truncate text-sm font-extrabold text-ink">{{ $matchedUser->name }}</h3>
                                <p class="mt-0.5 truncate text-xs text-gray-500">
                                    {{ $matchedUser->vendorProfile?->store_name ? 'متجر: ' . $matchedUser->vendorProfile->store_name : 'ملف مستخدم في سوق غزة' }}
                                </p>
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- فلاتر المنتجات والترتيب --}}
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b border-gray-100 pb-4">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('search', array_merge(request()->except('category', 'page'))) }}"
                   class="rounded-xl px-3.5 py-1.5 text-xs font-bold transition {{ !$categoryFilter ? 'bg-primary text-white shadow-sm' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
                    الكل
                </a>
                @foreach ($categories as $cat)
                    <a href="{{ route('search', array_merge(request()->except('page'), ['category' => $cat->id])) }}"
                       class="rounded-xl px-3.5 py-1.5 text-xs font-bold transition {{ (string)$categoryFilter === (string)$cat->id ? 'bg-primary text-white shadow-sm' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
                        {{ $cat->name }}
                    </a>
                @endforeach
            </div>

            {{-- الترتيب --}}
            <form method="GET" action="{{ route('search') }}" class="flex items-center gap-2 text-xs">
                <input type="hidden" name="q" value="{{ $term }}">
                @if ($categoryFilter)
                    <input type="hidden" name="category" value="{{ $categoryFilter }}">
                @endif
                <label for="sort-select" class="font-bold text-gray-500">الترتيب:</label>
                <select id="sort-select" name="sort" onchange="this.form.submit()" class="rounded-xl border-gray-200 bg-white py-1.5 pe-8 ps-3 text-xs font-bold text-ink shadow-sm outline-none focus:border-primary">
                    <option value="latest" {{ $sort === 'latest' ? 'selected' : '' }}>الأحدث</option>
                    <option value="price_asc" {{ $sort === 'price_asc' ? 'selected' : '' }}>السعر: من الأقل للأعلى</option>
                    <option value="price_desc" {{ $sort === 'price_desc' ? 'selected' : '' }}>السعر: من الأعلى للأقل</option>
                </select>
            </form>
        </div>

        {{-- شبكة المنتجات --}}
        @if ($products->isNotEmpty())
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-4">
                @foreach ($products as $product)
                    @include('partials.product-card', ['product' => $product])
                @endforeach
            </div>

            <div class="mt-8">
                {{ $products->links() }}
            </div>
        @else
            <div class="my-12 rounded-3xl border border-dashed border-gray-200 bg-white p-12 text-center">
                <span class="inline-block text-5xl">🔍</span>
                <h3 class="mt-4 text-base font-extrabold text-ink">لم نجد أي منتجات مطابقة لـ "{{ $term }}"</h3>
                <p class="mt-1 text-xs text-gray-500">جرب كتابة كلمات بحث مختلفة، أو تصفح المتاجر والتصنيفات المتوفرة.</p>
                <div class="mt-6 flex justify-center gap-3">
                    <a href="{{ route('home') }}" class="rounded-xl bg-gray-100 px-4 py-2 text-xs font-bold text-gray-700 hover:bg-gray-200">الرئيسية</a>
                    <a href="{{ route('stores.index') }}" class="rounded-xl bg-primary px-4 py-2 text-xs font-bold text-white hover:bg-primary-600">تصفح المتاجر</a>
                </div>
            </div>
        @endif
    </div>
@endsection
