@php
    /** @var \App\Models\Product $product */
    $store = $cardStore ?? $product->vendor?->vendorProfile;
    $hasDiscount = $product->discount_percentage !== null;
    $price = \App\Support\Money::format($product->selling_price, false);
    $initial = mb_substr($product->name, 0, 1);
    $imageUrl = $product->thumbnail ? Storage::disk('public')->url($product->thumbnail) : '';

    $favoriteIds = $favoriteIds ?? (auth()->check() ? auth()->user()->favorites()->pluck('product_id')->all() : []);
    $isFavorite = in_array($product->id, $favoriteIds, true);
    $large = $large ?? false;
    $catalogOnly = $store?->isCatalogOnly() ?? false;
@endphp

<article class="product-card {{ $large ? 'product-card-large' : '' }}">
    <div class="product-image-wrap">
        <button type="button" class="block h-full w-full" style="border:0;padding:0;background:none"
                data-product
                aria-label="معاينة {{ $product->name }}"
                data-discount="{{ $product->discount_percentage }}"
                data-name="{{ $product->name }}"
                data-price="{{ $price }}"
                data-compare="{{ $hasDiscount ? number_format((float) $product->compare_at_price, 2) : '' }}"
                data-image="{{ $imageUrl }}"
                data-description="{{ $product->description }}"
                data-store="{{ $store?->store_name }}"
                data-store-url="{{ $store ? route('stores.show', $store) : '' }}"
                data-add-url="{{ route('cart.add', $product) }}"
                data-sold="{{ $product->stock < 1 ? '1' : '0' }}" data-catalog-only="{{ $catalogOnly || $product->stock < 1 ? '1' : '0' }}"
                data-authed="{{ auth()->check() ? '1' : '0' }}">

            @if ($imageUrl)
                <img src="{{ $imageUrl }}" alt="{{ $product->name }}" class="product-image" loading="lazy">
            @else
                <span class="product-image-placeholder">{{ $initial }}</span>
            @endif

            @if ($hasDiscount)
                <span class="product-badge">خصم {{ $product->discount_percentage }}%</span>
            @elseif ($product->is_featured)
                <span class="product-badge">مميز</span>
            @endif
        </button>

        @auth
            <form method="POST" action="{{ route('favorites.toggle', $product) }}" style="margin:0">
                @csrf
                <button type="submit" class="heart-button" title="{{ $isFavorite ? 'إزالة من المفضلة' : 'إضافة إلى المفضلة' }}"
                        @if ($isFavorite) style="color:#c94242" @endif>
                    <svg width="17" height="17" fill="{{ $isFavorite ? 'currentColor' : 'none' }}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                        <path d="M20.8 4.7a5.5 5.5 0 0 0-7.8 0L12 5.8l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.5a5.5 5.5 0 0 0 0-7.8Z"/>
                    </svg>
                </button>
            </form>
        @endauth
    </div>

    <div class="product-info">
        @if ($store)
            <a href="{{ route('stores.show', $store) }}" class="product-store">{{ $store->store_name }}</a>
        @endif

        <h3>{{ $product->name }}</h3>

        <div class="product-footer">
            <div class="price">
                <strong>{{ $price }} <small style="font-size:9px;font-weight:700">شيكل</small></strong>
                @if ($hasDiscount)
                    <del>{{ \App\Support\Money::format($product->compare_at_price) }}</del>
                @endif
            </div>

            @if ($product->stock < 1)
                <div class="grid gap-1 text-center text-xs">
                    <button type="button" disabled class="rounded-lg bg-rose-100 px-2 py-2 font-bold text-rose-800">نفدت الكمية</button>
                    @auth
                        <form method="POST" action="{{ route('stock.watch',$product) }}">@csrf
                            <button type="submit" class="font-bold text-primary">أبلغني عند التوفر</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}">تسجيل الدخول للتنبيه</a>
                    @endauth
                </div>
            @elseif ($catalogOnly)
                <a href="{{ $store ? route('stores.show', $store) : '#' }}" class="add-button catalog-link" style="text-decoration:none;background:#f1f5f9;color:#475569">
                    <span>عرض فقط</span>
                </a>
            @else
                @auth
                    <form method="POST" action="{{ route('cart.add', $product) }}" style="margin:0">
                        @csrf
                        <button type="submit" class="add-button"
                            @if ($store?->opens_at && $store->closes_at)
                                data-open="{{ substr($store->opens_at,0,5) }}" data-close="{{ substr($store->closes_at,0,5) }}"
                                @disabled(! $store->isOpenNow())
                            @endif
                            aria-label="أضف {{ $product->name }} للسلة">
                            <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path d="M12 5v14M5 12h14"/>
                            </svg>
                            <span>أضف للسلة</span>
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="add-button" aria-label="أضف {{ $product->name }} للسلة" style="text-decoration:none">
                        <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path d="M12 5v14M5 12h14"/>
                        </svg>
                        <span>أضف للسلة</span>
                    </a>
                @endauth
            @endif
        </div>
    </div>
</article>
