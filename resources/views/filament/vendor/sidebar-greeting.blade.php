@php
    $user = auth()->user();
    $store = $user?->vendorProfile;
    $delivery = $user?->deliveryProfile;
    $isVendorPanel = filament()->getCurrentPanel()?->getId() === 'vendor';
    $storeTypeLabel = $store ? (\App\Models\VendorProfile::storeTypes()[$store->store_type] ?? $store->store_type) : null;
    $isActiveDriver = $user && $user->hasRole('delivery') && $delivery?->is_active;
@endphp

@if ($isVendorPanel && $user)
    <div class="mx-3 mb-3 rounded-2xl border border-emerald-500/20 bg-emerald-500/10 p-3 text-right dark:border-emerald-400/20 dark:bg-emerald-950/40">
        <p class="text-xs font-extrabold text-slate-900 dark:text-white">أهلاً {{ $user->name }}</p>
        @if ($store)
            <p class="mt-0.5 text-[11px] font-bold text-emerald-700 dark:text-emerald-300">
                {{ $store->store_name }}
                @if ($storeTypeLabel)
                    <span class="font-normal text-slate-500 dark:text-slate-400">· {{ $storeTypeLabel }}</span>
                @endif
            </p>
        @endif
        @if ($isActiveDriver)
            <span class="mt-1.5 inline-flex items-center gap-1 rounded-lg bg-sky-500/15 px-2 py-0.5 text-[10px] font-bold text-sky-700 dark:text-sky-300">
                🚚 مندوب توصيل
            </span>
        @endif
    </div>
@endif
