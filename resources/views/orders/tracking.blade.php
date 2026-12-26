@extends('layouts.app')

@section('title', 'تتبّع الطلب '.$order->order_number)

@section('content')

    @php
        $steps = [
            'pending_confirmation' => ['label' => 'تم إنشاء الطلب', 'icon' => '🧾', 'hint' => 'بانتظار تأكيد المتجر'],
            'confirmed' => ['label' => 'تم تأكيد الطلب', 'icon' => '✅', 'hint' => 'المتجر استلم طلبك'],
            'preparing' => ['label' => 'قيد التجهيز عند البائع', 'icon' => '👨‍🍳', 'hint' => 'يتم تجهيز طلبك الآن'],
            'ready_for_pickup' => ['label' => 'جاهز للاستلام', 'icon' => '📦', 'hint' => 'صاحب المحل جهّز الطلب بانتظار تأكيد مندوب التوصيل'],
            'assigned' => ['label' => 'تم إسناد المندوب', 'icon' => '🛵', 'hint' => 'تم تعيين مندوب لاستلام الطلب'],
            'out_for_delivery' => ['label' => 'في الطريق إليك', 'icon' => '🚚', 'hint' => 'المندوب في طريقه للتوصيل'],
            'delivered' => ['label' => 'تم التوصيل', 'icon' => '🏠', 'hint' => 'وصل طلبك بنجاح'],
        ];

        if ($order->isPickup()) {
            $steps['ready_for_pickup']['hint']='الطلب جاهز، توجّه إلى المتجر لاستلامه';
            unset($steps['assigned'],$steps['out_for_delivery']);
            $steps['delivered']['label']='تم الاستلام من المتجر';
        }
        $status = $order->status;
        $isCancelled = $status === 'cancelled';
        $isFailed = $status === 'delivery_failed';
        $keys = array_keys($steps);
        $currentIndex = array_search($status, $keys, true);
        $currentIndex = $currentIndex === false ? 0 : $currentIndex;
    @endphp

    @if($order->isPickup())
        <div class="panel mb-4 p-4">استلام شخصي · {{ $order->vendor?->vendorProfile?->full_address }}
            @if($order->status===\App\Models\Order::STATUS_PENDING && $order->payment_status==='unpaid')
                <form method="post" action="{{ route('orders.cancel-pickup',$order) }}" onsubmit="return confirm('إلغاء الحجز وإعادة الكمية للمتجر؟')">@csrf
                    <button class="text-red-600 underline">إلغاء حجز الاستلام</button>
                </form>
            @endif
            @if(!$order->isTerminal() && $order->pickup_code)
                <p>رمز الاستلام <b dir="ltr" class="text-xl tracking-widest">{{ $order->pickup_code }}</b> · أعطه للبائع عند الاستلام فقط.</p>
            @endif
        </div>
    @elseif(!$order->delivery_user_id && !$order->isTerminal())

        <p class="panel p-4">بانتظار مندوب متاح · {{ $order->waiting_reason }}</p>
    @endif
    <div class="page-head">
        <div>
            <span class="eyebrow">تتبّع مباشر</span>
            <h1>طلب {{ $order->order_number }}</h1>
            <p>من {{ $order->vendor->vendorProfile?->store_name ?? $order->vendor->name }} · {{ number_format((float) $order->total, 2) }} شيكل</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('orders.show', $order) }}" class="btn-ghost">الفواتير</a>
            <a href="{{ route('orders.index') }}" class="btn-ghost">← طلباتي</a>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        {{-- الخط الزمني --}}
        <section class="panel p-5 lg:col-span-2">
            @if ($isCancelled)
                <div class="mb-5 rounded-xl bg-red-50 px-4 py-3 text-sm font-bold text-red-600">
                    تم إلغاء هذا الطلب.
                </div>
            @elseif ($isFailed)
                <div class="mb-5 rounded-xl bg-red-50 px-4 py-3 text-sm font-bold text-red-600">
                    تعذّر توصيل هذا الطلب. يرجى مراجعة المتجر أو الدعم.
                </div>
            @else
                <div class="mb-5 flex items-center justify-between gap-2">
                    <h2 class="text-sm font-extrabold text-ink">حالة الطلب</h2>
                    <span class="rounded-full bg-primary/10 px-3 py-1 text-[11px] font-extrabold text-primary" data-status-label>{{ \App\Models\Order::statusLabels()[$status] ?? $status }}</span>
                    <span class="tracking-live" title="تحديث مباشر"></span>
                </div>
            @endif

            <ol class="tracking-steps" data-tracking="{{ route('orders.status', $order) }}" data-status="{{ $status }}">
                @foreach ($steps as $key => $step)
                    @php
                        $index = $loop->index;
                        $done = $index <= $currentIndex && ! $isCancelled;
                        $active = $index === $currentIndex && ! $isCancelled;
                    @endphp

                    <li class="tracking-step {{ $done ? 'is-done' : '' }} {{ $active ? 'is-active' : '' }}" data-step="{{ $index }}">
                        <span class="tracking-node">{{ $step['icon'] }}</span>
                        <div class="tracking-copy">
                            <p class="tracking-label">{{ $step['label'] }}</p>
                            <p class="tracking-hint">{{ $step['hint'] }}</p>
                            @if ($active)
                                <span class="tracking-badge">الحالة الحالية</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>

            <div class="mt-6 rounded-xl bg-gray-50 p-4 text-[11px] text-gray-500">
                <p>تاريخ إنشاء الطلب: <strong class="text-ink">{{ $order->created_at?->format('Y-m-d H:i') }}</strong></p>
                <p class="mt-1">آخر تحديث: <strong class="text-ink" data-updated-at>{{ $order->updated_at?->format('Y-m-d H:i') }}</strong></p>
            </div>

            @if ($order->status === \App\Models\Order::STATUS_DELIVERED && (int) $order->user_id === (int) auth()->id())
                <div class="mt-4 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
                    @if ($order->customer_confirmed_at)
                        <p class="text-xs font-extrabold text-emerald-800">
                            ✓ تم استلام الطلب وتأكيد التسليم من قِبل الزبون ({{ $order->customer_confirmed_at->format('Y-m-d H:i') }})
                        </p>
                    @else
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p class="text-xs font-extrabold text-emerald-900">هل استلمت طلبك من المندوب؟</p>
                                <p class="text-[11px] text-emerald-700">اضغط لتأكيد استلام الطلب وإغلاق دورة التوصيل.</p>
                            </div>
                            <form method="POST" action="{{ route('orders.confirm-receipt', $order) }}">
                                @csrf
                                <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-extrabold text-white transition hover:bg-emerald-700">
                                    تم تأكيد تسليم الطلب
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            @endif
        </section>

        {{-- بطاقة التوصيل --}}
        <aside class="space-y-4">
            <section class="panel p-5">
                <h2 class="text-sm font-extrabold text-ink">عنوان التوصيل</h2>
                <p class="mt-2 text-xs leading-6 text-gray-600">
                    {{ $order->shipping_address }}
                    @if ($order->deliveryZone)
                        <br><span class="text-gray-400">المنطقة: {{ $order->deliveryZone->name }}</span>
                    @endif
                </p>

                @if ($order->delivery_company_id || $order->delivery_user_id)
                    <div class="mt-4 space-y-2 border-t pt-3 text-xs" style="border-color:#eef3f0">
                        @if ($order->deliveryCompany)
                            <p class="flex justify-between"><span class="text-gray-500">شركة التوصيل</span><strong class="text-ink">{{ $order->deliveryCompany->name }}</strong></p>
                        @endif
                        @if ($order->deliveryUser)
                            <p class="flex justify-between"><span class="text-gray-500">المندوب</span><strong class="text-ink">{{ $order->deliveryUser->name }}</strong></p>
                            <p>المدة المتوقعة بعد الاستلام {{ $order->deliveryUser->deliveryProfile?->eta_minutes ?? 30 }} دقيقة</p>
                            @if ($order->deliveryUser->phone)
                                <p class="flex justify-between"><span class="text-gray-500">جوال المندوب</span><a dir="ltr" href="tel:{{ $order->deliveryUser->phone }}" class="font-bold text-primary">{{ $order->deliveryUser->phone }}</a></p>
                            @endif
                            @if ($order->status === \App\Models\Order::STATUS_OUT_FOR_DELIVERY)
                                <button type="button"
                                        onclick="window.Livewire?.dispatch('open-courier-chat', { orderId: {{ $order->id }} })"
                                        class="mt-2 flex w-full items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-3 py-2 text-xs font-extrabold text-white transition hover:bg-emerald-700">
                                    <span>مراسلة المندوب الآن</span>
                                </button>
                            @endif
                        @endif
                        @if ($order->delivery_accepted_at)
                            <div class="mt-2 flex items-center gap-1.5 rounded-lg bg-emerald-50 px-2.5 py-1.5 text-[11px] font-bold text-emerald-700">
                                <span class="inline-block size-2 rounded-full bg-emerald-500"></span>
                                <span>تم قبول مهمة التوصيل وتأكيد الاستلام</span>
                            </div>
                        @else
                            <div class="mt-2 flex items-center gap-1.5 rounded-lg bg-amber-50 px-2.5 py-1.5 text-[11px] font-semibold text-amber-700">
                                <span class="inline-block size-2 rounded-full bg-amber-500"></span>
                                <span>بانتظار تأكيد استلام التوصيل</span>
                            </div>
                        @endif
                    </div>
                @else
                    <p class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-[11px] font-semibold text-amber-700">
                        لم يُسند مندوب لهذا الطلب بعد.
                    </p>
                @endif
            </section>

            <section class="panel p-5">
                <h2 class="text-sm font-extrabold text-ink">ملخص الطلب</h2>

                <ul class="mt-3 space-y-2">
                    @foreach ($order->items as $item)
                        <li class="flex items-center justify-between gap-2 text-[11px] text-gray-600">
                            <span class="truncate">{{ $item->product_name }} × {{ $item->quantity }}</span>
                            <span class="shrink-0 font-bold">{{ number_format((float) $item->total, 2) }}</span>
                        </li>
                    @endforeach
                </ul>

                <div class="mt-3 space-y-1 border-t pt-3 text-[11px]" style="border-color:#eef3f0">
                    <div class="flex justify-between text-gray-500"><span>المنتجات</span><span>{{ number_format((float) $order->subtotal, 2) }} شيكل</span></div>
                    <div class="flex justify-between text-gray-500"><span>التوصيل</span><span>{{ number_format((float) $order->delivery_fee, 2) }} شيكل</span></div>
                    <div class="flex justify-between pt-1 text-sm font-extrabold text-primary"><span>الإجمالي</span><span>{{ number_format((float) $order->total, 2) }} شيكل</span></div>
                </div>
            </section>
        </aside>
    </div>

@endsection

@push('scripts')
<script>
(function () {
    const tracker = document.querySelector('[data-tracking]');
    if (!tracker) return;

    const url = tracker.dataset.tracking;
    let lastStatus = tracker.dataset.status;
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function toast(message) {
        const el = document.getElementById('mini-toast');
        if (!el) return;
        el.textContent = message;
        el.style.background = '#043b2d';
        el.style.opacity = '1';
        el.style.transform = 'translate(-50%, 0)';
        clearTimeout(window.__trackToast);
        window.__trackToast = setTimeout(() => {
            el.style.opacity = '0';
            el.style.transform = 'translate(-50%, 20px)';
        }, 3200);
    }

    function render(data) {
        document.querySelectorAll('[data-step]').forEach((step) => {
            const index = Number(step.dataset.step);
            step.classList.toggle('is-done', !data.cancelled && index <= data.index);
            step.classList.toggle('is-active', !data.cancelled && index === data.index);
        });

        const badge = document.querySelector('[data-status-label]');
        if (badge) badge.textContent = data.label;

        const updated = document.querySelector('[data-updated-at]');
        if (updated && data.updated_at) updated.textContent = data.updated_at;

        if (!reduce) {
            const active = document.querySelector('.tracking-step.is-active .tracking-node');
            if (active) {
                active.classList.remove('just-changed');
                void active.offsetWidth;
                active.classList.add('just-changed');
            }
        }
    }

    async function poll() {
        try {
            const response = await fetch(url, { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
            if (!response.ok) return;
            const data = await response.json();

            if (data.driver_id !== @js($order->delivery_user_id) || (@js($order->isPickup()) && data.status !== lastStatus)) {
                location.reload()
                return
            }
            if (data.status !== lastStatus) {
                lastStatus = data.status;
                render(data);
                toast('تم تحديث حالة الطلب: ' + data.label);
                window.SouqAudio?.playNotificationSound();

                if (data.driver) {
                    const block = document.querySelector('[data-driver-name]');
                    if (block) block.textContent = data.driver;
                }
            } else {
                render(data);
            }
        } catch (e) {
            // تجاهل أخطاء الشبكة المؤقتة
        }
    }

    setInterval(poll, 8000);
})();
</script>
@endpush
