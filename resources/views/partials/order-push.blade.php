@if (auth()->check() && \App\Models\PushSubscription::eligible(auth()->user()) && \App\Models\PushSubscription::configured())
    @php($device = \App\Models\PushSubscription::currentDevice(auth()->user()))
    <section id="order-push" dir="rtl"
        data-key="{{ config('webpush.public_key') }}"
        data-device="{{ $device?->endpoint_hash }}"
        data-url="{{ route('push.store', [], false) }}"
        data-test-url="{{ route('push.test', [], false) }}"
        class="my-4 flex scroll-mt-24 flex-wrap items-center gap-3 rounded-2xl border border-emerald-600/20 bg-white p-4 text-start shadow-sm dark:bg-gray-900">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-emerald-500/10 text-emerald-700 dark:text-emerald-400">
            <svg aria-hidden="true" class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21a3 3 0 0 0 4 0"/>
            </svg>
        </span>
        <div class="min-w-0 flex-1 basis-44">
            <h2 class="text-sm font-bold text-gray-900 dark:text-white">إشعارات الطلبات على هذا الجهاز وتنبيهات المفضلة</h2>
            <p data-status role="status" class="mt-1 text-xs leading-5 text-gray-600 dark:text-gray-300">استقبل تنبيهات الطلبات والمفضلة حتى لو أغلقت الموقع.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" data-test hidden class="rounded-xl bg-emerald-700 px-3 py-2 text-xs font-bold text-white hover:bg-emerald-800 disabled:opacity-50">إرسال تجربة</button>
            <button type="button" data-toggle disabled class="rounded-xl border border-emerald-600/40 px-3 py-2 text-xs font-bold text-emerald-800 hover:bg-emerald-500/10 disabled:opacity-50 dark:text-emerald-300">تفعيل الإشعارات</button>
        </div>
    </section>
    @vite('resources/js/order-push.js')
@endif
