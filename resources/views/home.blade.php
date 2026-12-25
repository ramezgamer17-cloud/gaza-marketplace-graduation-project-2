@extends('layouts.app')

@section('title', 'الرئيسية')

@section('content')

    {{-- الهيرو (بعرض الشاشة كامل) --}}
    <div style="width:100vw; margin-inline:calc(50% - 50vw); margin-top:-24px">
        <section class="hero">
            <img src="{{ $settings->heroImageUrl() }}" fetchpriority="high" alt="سوق غزة">
            <div class="hero-shade"></div>

            <div class="shell hero-content">
                <span class="hero-kicker">
                    <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path d="m12 3 1.4 4.6L18 9l-4.6 1.4L12 15l-1.4-4.6L6 9l4.6-1.4L12 3Z"/>
                    </svg>
                    {{ $settings->heroBadgeText() }}
                </span>

                <h1>
                    {{ $settings->heroTitleText() }}<br>
                    <em>{{ $settings->heroTitleAccentText() }}</em>
                </h1>

                <p>{{ $settings->heroSubtitleText() }}</p>

                <div class="hero-actions">
                    <a href="{{ route('stores.index') }}" class="primary-button">
                        تسوّق الآن
                        <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path d="M19 12H5M11 18l-6-6 6-6"/>
                        </svg>
                    </a>
                    <span>
                        <svg width="19" height="19" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                            <path d="M3 6h11v11H3zM14 10h4l3 4v3h-7z"/><circle cx="7" cy="19" r="2"/><circle cx="18" cy="19" r="2"/>
                        </svg>
                        توصيل سريع إلى باب المنزل
                    </span>
                </div>
            </div>

            @if ($stores->isNotEmpty())
                <div class="hero-stat">
                    <b data-count="{{ $stores->count() + $categories->sum('products_count') }}">{{ $stores->count() + $categories->sum('products_count') }}</b>
                    <span>متجر ومنتج<br>في مكان واحد</span>
                </div>
            @endif
        </section>
    </div>

    {{-- شريط الثقة --}}
    <div class="shell" style="position:relative;z-index:6;margin-top:-26px">
        <div class="trust-strip reveal">
            <div class="trust-item">
                <span class="trust-ico">
                    <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M3 6h11v11H3zM14 10h4l3 4v3h-7z"/><circle cx="7" cy="19" r="2"/><circle cx="18" cy="19" r="2"/></svg>
                </span>
                <div><b>توصيل سريع</b><span>من المتجر إلى بابك</span></div>
            </div>
            <div class="trust-item">
                <span class="trust-ico">
                    <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M12 3 4 6v6c0 5 3.5 7.5 8 9 4.5-1.5 8-4 8-9V6l-8-3Z"/><path d="m9 12 2 2 4-4"/></svg>
                </span>
                <div><b>دفع آمن</b><span>عبر جوال بي</span></div>
            </div>
            <div class="trust-item">
                <span class="trust-ico">
                    <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="M4 10v11h16V10M3 4h18l-2 6H5L3 4Z"/><path d="M8 21v-6h8v6"/></svg>
                </span>
                <div><b>متاجر موثوقة</b><span>أصحاب متاجر حقيقيون</span></div>
            </div>
        </div>
    </div>

    {{-- قصص المتاجر (24 ساعة) --}}
    @if (isset($storyGroups) && $storyGroups->isNotEmpty())
        <section class="mt-6 reveal" x-data="{
            groups: @js($storyGroups->values()),
            open: false,
            picker: false,
            togglePicker() {
                this.picker = !this.picker;
                const video = this.$refs.player;
                if (this.picker) {
                    this.stopTimer();
                    video?.pause();
                } else if (video) video.play().catch(() => {});
                else this.startTimer();
            },
            groupIndex: 0,
            storyIndex: 0,
            progress: 0,
            timer: null,
            imageDurationMs: 10000,
            get currentGroup() { return this.groups[this.groupIndex] ?? null; },
            get currentStory() { return this.currentGroup?.stories?.[this.storyIndex] ?? null; },
            openGroup(idx) {
                this.picker = false;
                this.groupIndex = idx;
                this.storyIndex = 0;
                this.open = true;
                document.body.style.overflow = 'hidden';
                this.markViewed();
                this.startTimer();
            },
            close() {
                this.stopTimer();
                this.open = false;
                this.picker = false;
                this.$refs.player?.pause();
                document.body.style.overflow = '';
            },
            stopTimer() {
                if (this.timer) {
                    clearInterval(this.timer);
                    this.timer = null;
                }
            },
            startTimer() {
                this.stopTimer();
                this.progress = 0;
                const s = this.currentStory;
                const upcoming = this.currentGroup?.stories[this.storyIndex + 1] ?? this.groups[this.groupIndex + 1]?.stories[0];
                if (upcoming?.media_type === 'image' && !navigator.connection?.saveData) {
                    const preview = new Image();
                    preview.fetchPriority = 'low';
                    preview.src = upcoming.media_url;
                }
                if (!s || s.media_type === 'video') return;
                const stepMs = 50;
                const increment = (stepMs / this.imageDurationMs) * 100;
                this.timer = setInterval(() => {
                    this.progress += increment;
                    if (this.progress >= 100) {
                        this.next();
                    }
                }, stepMs);
            },
            syncVideoProgress(el) {
                if (!el || !el.duration || Number.isNaN(el.duration)) return;
                this.progress = Math.min(100, (el.currentTime / el.duration) * 100);
            },
            next() {
                if (this.picker) return;
                if (!this.currentGroup) { this.close(); return; }
                if (this.storyIndex + 1 < this.currentGroup.stories.length) {
                    this.storyIndex++;
                    this.markViewed();
                    this.startTimer();
                } else if (this.groupIndex + 1 < this.groups.length) {
                    this.groupIndex++;
                    this.storyIndex = 0;
                    this.markViewed();
                    this.startTimer();
                } else {
                    this.close();
                }
            },
            prev() {
                if (this.picker) return;
                if (this.storyIndex > 0) {
                    this.storyIndex--;
                    this.startTimer();
                } else if (this.groupIndex > 0) {
                    this.groupIndex--;
                    this.storyIndex = Math.max(0, (this.groups[this.groupIndex]?.stories?.length ?? 1) - 1);
                    this.startTimer();
                }
            },
            markViewed() {
                const s = this.currentStory;
                if (!s || s.viewed) return;
                s.viewed = true;
                if (this.currentGroup) {
                    this.currentGroup.has_unviewed = this.currentGroup.stories.some(item => !item.viewed);
                }
                const token = document.querySelector('meta[name=csrf-token]')?.content;
                fetch(s.view_url, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': token ?? '', 'Accept': 'application/json' }
                }).catch(() => {});
            }
        }">
            <div class="mb-3 flex items-center justify-between">
                <div>
                    <span class="eyebrow">جديد اليوم</span>
                    <h2 class="text-lg font-extrabold text-ink">قصص المتاجر</h2>
                </div>
            </div>

            <div class="flex gap-3.5 overflow-x-auto pb-2">
                <template x-for="(group, idx) in groups" :key="group.vendor_id">
                    <button type="button"
                            @click="openGroup(idx)"
                            class="flex w-20 shrink-0 flex-col items-center gap-1.5 text-center group focus:outline-none">
                        <span class="rounded-full p-[3px] transition-transform group-hover:scale-105"
                              :class="group.has_unviewed ? 'bg-gradient-to-tr from-emerald-500 via-teal-400 to-amber-400 shadow-md' : 'bg-slate-200'">
                            <span class="grid size-16 place-items-center overflow-hidden rounded-full border-2 border-white bg-emerald-700 text-lg font-extrabold text-white">
                                <template x-if="group.logo_url">
                                    <img :src="group.logo_url" :alt="group.store_name" class="size-full object-cover">
                                </template>
                                <template x-if="!group.logo_url">
                                    <span x-text="group.store_name.slice(0, 1)"></span>
                                </template>
                            </span>
                        </span>
                        <span class="w-full truncate text-[11px] font-bold text-ink" x-text="group.store_name"></span>
                    </button>
                </template>
            </div>

            {{-- عارض القصص بملء الشاشة (Facebook-style Overlay) --}}
            <template x-teleport="body">
                <div x-show="open"
                     x-cloak
                     @click.self="close()"
                     @keydown.escape.window="if(open) picker ? togglePicker() : close()"
                     @keydown.arrow-left.window="if(open) next()"
                     @keydown.arrow-right.window="if(open) prev()"
                     class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/95 p-3 sm:p-6 backdrop-blur-md">
                    <div class="relative flex h-[92vh] w-full max-w-md flex-col overflow-hidden rounded-3xl bg-slate-950 text-white shadow-2xl ring-1 ring-white/10">
                        {{-- Animated Progress Bars --}}
                        <div class="flex gap-1.5 px-3 pt-3">
                            <template x-for="(st, sIdx) in (currentGroup?.stories ?? [])" :key="st.id">
                                <div class="h-1 flex-1 overflow-hidden rounded-full bg-white/25">
                                    <div class="h-full rounded-full bg-white transition-[width] duration-75 ease-linear"
                                         :style="`width: ${sIdx < storyIndex ? 100 : (sIdx === storyIndex ? progress : 0)}%`"></div>
                                </div>
                            </template>
                        </div>

                        {{-- Header --}}
                        <div class="flex items-center justify-between px-4 py-3">
                            <a :href="currentGroup?.store_url ?? '#'" class="flex items-center gap-2.5 text-white no-underline">
                                <span class="grid size-9 place-items-center overflow-hidden rounded-full bg-emerald-600 text-xs font-extrabold ring-2 ring-white/20">
                                    <template x-if="currentGroup?.logo_url">
                                        <img :src="currentGroup.logo_url" class="size-full object-cover">
                                    </template>
                                    <template x-if="!currentGroup?.logo_url">
                                        <span x-text="currentGroup?.store_name?.slice(0, 1)"></span>
                                    </template>
                                </span>
                                <div>
                                    <p class="text-xs font-extrabold text-white" x-text="currentGroup?.store_name"></p>
                                    <p class="text-[10px] text-white/60" x-text="currentStory?.created_human"></p>
                                </div>
                            </a>
                            <button type="button" @click="togglePicker()" :aria-expanded="picker" aria-label="عرض متاجر الستوري" class="grid size-10 place-items-center rounded-full bg-white/15">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" :class="picker && 'rotate-180'"><path d="m6 9 6 6 6-6"/></svg>
                            </button>
                            <button type="button" @click="close()" class="grid size-8 place-items-center rounded-full bg-white/15 text-sm font-bold text-white transition hover:bg-white/25">✕</button>
                        </div>

                        <div x-show="picker" x-transition.opacity class="flex shrink-0 gap-3 overflow-x-auto bg-slate-900 p-3">
                            <template x-for="(shop,i) in groups" :key="i">
                                <button type="button" class="w-20 shrink-0 text-center text-xs text-white" @click="openGroup(i)">
                                    <span class="mx-auto grid size-14 place-items-center overflow-hidden rounded-full bg-emerald-800 ring-2" :class="i===groupIndex ? 'ring-white' : 'ring-emerald-400'">
                                        <template x-if="shop.logo_url"><img :src="shop.logo_url" loading="lazy" class="size-full object-cover"></template>
                                        <template x-if="!shop.logo_url"><span x-text="shop.store_name.slice(0,1)"></span></template>
                                    </span>
                                    <span class="mt-2 block truncate" x-text="(shop.is_favorite ? '♥ ' : '') + shop.store_name"></span>
                                </button>
                            </template>
                        </div>
                        {{-- Media --}}
                        <div class="relative flex flex-1 items-center justify-center overflow-hidden bg-black">
                            <template x-if="open && currentStory && currentStory.media_type === 'video'">
                                <video x-ref="player" :src="currentStory.media_url"
                                       controls
                                       autoplay
                                       playsinline
                                       @timeupdate="syncVideoProgress($event.target)"
                                       @ended="next()"
                                       class="max-h-full w-full object-contain"></video>
                            </template>
                            <template x-if="open && currentStory && currentStory.media_type !== 'video'">
                                <img :src="currentStory.media_url" class="max-h-full w-full object-contain select-none">
                            </template>

                            <button type="button" aria-label="القصة السابقة" @click="prev()" class="absolute top-0 right-0 w-1/3 text-right" :style="{ bottom: currentStory?.media_type==='video' ? '58px' : '0' }"><span class="m-2 rounded-full bg-black/50 px-3 py-2 text-white">›</span></button>
                            <button type="button" aria-label="القصة التالية" @click="next()" class="absolute top-0 left-0 w-1/3 text-left" :style="{ bottom: currentStory?.media_type==='video' ? '58px' : '0' }"><span class="m-2 rounded-full bg-black/50 px-3 py-2 text-white">‹</span></button>
                        </div>

                        {{-- Footer Caption / Link --}}
                        <div class="space-y-2 bg-slate-950/95 px-4 py-3 text-center" x-show="currentStory?.caption || currentStory?.link_url">
                            <p class="text-xs text-white/95" x-text="currentStory?.caption"></p>
                            <template x-if="currentStory?.link_url">
                                <a :href="currentStory.link_url" class="inline-block rounded-xl bg-emerald-600 px-4 py-1.5 text-xs font-bold text-white no-underline hover:bg-emerald-500">عرض التفاصيل</a>
                            </template>
                        </div>
                    </div>
                </div>
            </template>
        </section>
    @endif

    {{-- التصنيفات --}}
    @if ($categories->isNotEmpty())
        <section class="categories reveal">
            <div class="simple-heading">
                <div>
                    <span class="eyebrow">تسوّق حسب الفئة</span>
                    <h2>كل ما تحتاجه في مكان واحد</h2>
                </div>
                <a href="{{ route('stores.index') }}">
                    عرض الكل
                    <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path d="m9 18 6-6-6-6"/>
                    </svg>
                </a>
            </div>

            <div class="category-row" data-stagger>
                @php($tones = ['mint', 'blue', 'ice', 'lilac', 'sand'])
                @foreach ($categories->take(5) as $i => $category)
                    <a href="{{ route('stores.index') }}" class="category-card">
                        <span class="category-icon {{ $tones[$i % 5] }}">{{ mb_substr($category->name, 0, 1) }}</span>
                        <span>
                            <b>{{ $category->name }}</b>
                            <small>{{ $category->products_count }} منتج</small>
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- المتاجر --}}
    @if ($stores->isNotEmpty())
        <section id="stores" class="stores-section reveal">
            <div class="shell">
                <div class="section-heading">
                    <div>
                        <span class="eyebrow">متاجر موثوقة</span>
                        <h2>من حولك، إلى بابك</h2>
                    </div>
                    <div class="carousel-controls">
                        <button type="button" data-scroll="stores-row" data-dir="-1" aria-label="السابق">
                            <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="m9 18 6-6-6-6"/></svg>
                        </button>
                        <button type="button" data-scroll="stores-row" data-dir="1" aria-label="التالي">
                            <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="m9 18 6-6-6-6"/></svg>
                        </button>
                    </div>
                </div>

                <div class="store-row snap-row" id="stores-row" data-stagger>
                    @php($logoClasses = ['green', 'navy', 'orange', 'teal'])
                    @foreach ($stores as $i => $store)
                        <a href="{{ route('stores.show', $store) }}" class="store-card">
                            @if ($store->is_featured)
                                <span class="offer-tag">مميز</span>
                            @endif

                            <span class="store-logo {{ $logoClasses[$i % 4] }}" style="border-radius:999px">
                                @if ($store->logo)
                                    <img src="{{ Storage::disk('public')->url($store->logo) }}" alt="{{ $store->store_name }}">
                                @elseif ($store->cover)
                                    <img src="{{ Storage::disk('public')->url($store->cover) }}" alt="{{ $store->store_name }}">
                                @else
                                    {{ mb_substr($store->store_name, 0, 1) }}
                                @endif
                            </span>

                            <span class="store-copy">
                                <h3>{{ $store->store_name }}</h3>
                                <p>{{ $store->description ?: ($store->zone?->name ?? 'متجر على سوق غزة') }}</p>
                                <span class="rating">
                                    <b>★</b>
                                    {{ ($store->user?->products_count ?? 0).' منتج' }}
                                </span>
                            </span>

                            <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" style="color:#c8d6d1; transform: rotate(180deg)">
                                <path d="m9 18 6-6-6-6"/>
                            </svg>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- العروض --}}
    @if ($featuredProducts->isNotEmpty())
        <section class="deals-section reveal">
            <div class="simple-heading">
                <div>
                    <span class="eyebrow">عروض اليوم</span>
                    <h2>وفر أكثر، استمتع أكثر</h2>
                </div>
                <a href="{{ route('stores.index') }}">
                    عرض الكل
                    <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="m9 18 6-6-6-6"/></svg>
                </a>
            </div>

            <div class="product-row snap-row" data-stagger>
                @foreach ($featuredProducts as $product)
                    @include('partials.product-card', ['product' => $product, 'large' => $loop->index < 3])
                @endforeach
            </div>
        </section>
    @endif

    {{-- مختارات المتاجر --}}
    @if ($storeSections->isNotEmpty())
        <section id="picks" class="picks-section reveal">
            <div class="shell">
                <div class="section-heading">
                    <div>
                        <span class="eyebrow">مختارات المتاجر</span>
                        <h2>اختيارات أصحاب المتاجر</h2>
                    </div>
                    <span style="font-size:11px;color:var(--muted)">كل متجر يختار منتجاته بنفسه</span>
                </div>

                @foreach ($storeSections as $store)
                    <a href="{{ route('stores.show', $store) }}" class="store-strip" aria-label="زيارة متجر {{ $store->store_name }}"
                         @if ($store->cover) style="background-image:linear-gradient(100deg, rgba(4,59,45,.94) 0%, rgba(6,95,70,.82) 45%, rgba(15,52,90,.72) 100%), url('{{ Storage::disk('public')->url($store->cover) }}'); background-size:cover; background-position:center" @endif>
                        <span class="store-logo" style="flex:0 0 46px;height:46px;border-radius:999px;font-size:16px;border:2px solid rgba(255,255,255,.55)">
                            @if ($store->logo)
                                <img src="{{ Storage::disk('public')->url($store->logo) }}" alt="{{ $store->store_name }}">
                            @elseif ($store->cover)
                                <img src="{{ Storage::disk('public')->url($store->cover) }}" alt="{{ $store->store_name }}">
                            @else
                                {{ mb_substr($store->store_name, 0, 1) }}
                            @endif
                        </span>

                        <div>
                            <span>اختيارات {{ $store->showcaseProducts->count() }} منتج</span>
                            <h2>{{ $store->store_name }}</h2>
                            @include('partials.store-hours', ['shop' => $store])
                        </div>

                        <span class="strip-cta">زيارة المتجر ←</span>
                    </a>

                    <div class="carousel-controls" style="margin:0 0 10px; justify-content:flex-start">
                        <button type="button" data-scroll="picks-row-{{ $store->id }}" data-dir="-1" aria-label="السابق">
                            <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="m9 18 6-6-6-6"/></svg>
                        </button>
                        <button type="button" data-scroll="picks-row-{{ $store->id }}" data-dir="1" aria-label="التالي">
                            <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="m9 18 6-6-6-6"/></svg>
                        </button>
                    </div>

                    <div class="product-row snap-row picks-row" data-stagger id="picks-row-{{ $store->id }}" style="margin-bottom:26px">
                        @foreach ($store->showcaseProducts as $product)
                            @include('partials.product-card', ['product' => $product, 'cardStore' => $store])
                        @endforeach
                    </div>
                @endforeach
            </div>
        </section>
    @endif

@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-scroll]').forEach((button) => {
            button.addEventListener('click', () => {
                const row = document.getElementById(button.dataset.scroll);
                if (!row) return;
                const amount = Math.min(row.clientWidth * 0.8, 640);
                const direction = getComputedStyle(row).direction === 'rtl' ? -1 : 1;
                row.scrollBy({ left: direction * Number(button.dataset.dir) * amount, behavior: 'smooth' });
            });
        });
    </script>
@endpush
