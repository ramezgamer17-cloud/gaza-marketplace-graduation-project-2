@if ($shop?->opens_at && $shop->closes_at)
    <span class="shop-hours" data-open="{{ substr($shop->opens_at,0,5) }}" data-close="{{ substr($shop->closes_at,0,5) }}" data-closed="{{ $shop->isOpenNow() ? 0 : 1 }}">
        <strong>{{ $shop->isOpenNow() ? 'مفتوح' : 'مغلق' }}</strong>
        <bdi dir="ltr">{{ substr($shop->opens_at,0,5) }} – {{ substr($shop->closes_at,0,5) }}</bdi>
    </span>
@endif
