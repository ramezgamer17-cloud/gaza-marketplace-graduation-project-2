<x-filament-widgets::widget>
<x-filament::section heading="وردية التوصيل">
    <div wire:poll.20s class="space-y-3">
        @if($order)
            <p>مشغول · <a class="font-bold underline" href="{{ url('/delivery/orders/'.$order->id.'/edit') }}">{{ $order->order_number }}</a> · {{ $order::statusLabels()[$order->status] }}</p>
            <p>{{ $order->vendor?->vendorProfile?->store_name }} ← {{ $order->shipping_address }}</p>
            <a href="tel:{{ $order->vendor?->phone }}">اتصال بالمتجر</a> · <a href="tel:{{ $order->customer_phone }}">اتصال بالزبون</a>
            <p>لن يصلك إسناد آخر حتى انتهاء الطلب.</p>
        @else
            <form wire:submit="save" class="space-y-3">
                <div style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr))">
                    <label>حالة العمل<x-filament::input.wrapper><x-filament::input.select wire:model="settings.availability">
                        @foreach($this::STATES as $k=>$name)<option value="{{ $k }}">{{ $name }}</option>@endforeach
                    </x-filament::input.select></x-filament::input.wrapper></label>
                    <label>وسيلة النقل<x-filament::input.wrapper><x-filament::input.select wire:model="settings.vehicle_type">
                        <option value="">اختر وسيلة</option>
                        @foreach(array_unique([...$this::VEHICLES,$settings['vehicle_type'] ?? '']) as $name) @if($name)<option>{{ $name }}</option>@endif @endforeach
                    </x-filament::input.select></x-filament::input.wrapper></label>
                    <label>منطقة أو حيّ الانطلاق<x-filament::input.wrapper><x-filament::input.select wire:model="settings.zone_id">
                        <option value="">اختر منطقة</option>
                        @foreach($zones as $zone)<option value="{{ $zone->id }}">{{ $zone->parent?->name }} {{ $zone->name }}</option>@endforeach
                    </x-filament::input.select></x-filament::input.wrapper></label>
                    <label>المدة بعد الاستلام بالدقائق<x-filament::input.wrapper><x-filament::input type="number" list="eta-options" min="5" max="360" wire:model="settings.eta_minutes"/></x-filament::input.wrapper>
                    <datalist id="eta-options">@foreach([10,15,20,30,45,60] as $n)<option value="{{ $n }}">@endforeach</datalist></label>
                </div>
                <details>
                    <summary>نقطة انطلاق تقريبية (اختيارية لترتيب الطلبات، بدون تتبع مباشر)</summary>
                    <label>خط العرض <x-filament::input.wrapper><x-filament::input type="number" step="any" wire:model="settings.base_latitude"/></x-filament::input.wrapper></label>
                    <label>خط الطول <x-filament::input.wrapper><x-filament::input type="number" step="any" wire:model="settings.base_longitude"/></x-filament::input.wrapper></label>
                </details>
                <fieldset><legend>وجهات التسليم · تركها فارغة يسمح بكل الوجهات ضمن تغطية الشركة</legend>
                    @foreach($zones->whereNull('parent_id') as $zone)
                        <label style="margin-inline-end:16px"><input type="checkbox" wire:model="settings.destinations" value="{{ $zone->id }}"> {{ $zone->name }}</label>
                    @endforeach
                </fieldset>
                @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
                <x-filament::button type="submit">حفظ إعدادات العمل</x-filament::button>
            </form>
        @endif
    </div>
    @if($independent)
        <details class="space-y-3" @if($offers->isNotEmpty()) open @endif>
            <summary>نقاط الالتقاء والتسليم بين المندوبين</summary>
            <form wire:submit="addPoint" class="space-y-2">
                <label>المنطقة المجاورة <select wire:model="point.neighbor"><option value="">اختر</option>
                    @foreach($zones->whereNull('parent_id') as $zone)<option value="{{ $zone->id }}">{{ $zone->name }}</option>@endforeach
                </select></label>
                <label>اسم النقطة ووصف موقعها <input wire:model="point.name" maxlength="160" required></label>
                <x-filament::button type="submit">إضافة نقطة</x-filament::button>
            </form>
            @if($order?->status === \App\Models\Order::STATUS_SHIPPED && !$order->delivery_company_id)
                <form wire:submit="offerHandoff" class="space-y-2">
                    <label>الطلب <select wire:model="handoff.order"><option value="">اختر</option><option value="{{ $order->id }}">{{ $order->order_number }}</option></select></label>
                    <label>نقطة الالتقاء <select wire:model="handoff.point"><option value="">اختر</option>
                        @foreach($points as $point)<option value="{{ $point->id }}">{{ $point->name }}</option>@endforeach
                    </select></label>
                    <label>المندوب التالي <select wire:model="handoff.driver"><option value="">اختر</option>
                        @foreach($drivers as $driver)<option value="{{ $driver->user_id }}">{{ $driver->user?->name }} · {{ $driver->zone?->name }}</option>@endforeach
                    </select></label>
                    <x-filament::button type="submit">طلب تسليم مشترك</x-filament::button>
                </form>
            @endif
            @if($settled->isNotEmpty())
                <h3>حصصي من الطلبات المشتركة المكتملة</h3>
                @foreach($settled as $leg)
                    <p>{{ $leg->order_number }} · {{ number_format($leg->share_cents / 100, 2) }} شيكل</p>
                @endforeach
            @endif
            @foreach($offers as $offer)
                <p>{{ $offer->order_number }} · {{ $offer->name }} · حصة المندوب الأول {{ number_format($offer->share_cents/100,2) }} شيكل</p>
                @if($offer->receiver_id === auth()->id())
                    <x-filament::button wire:click="respondHandoff({{ $offer->id }}, true)" wire:confirm="هل استلمت الطرد فعلاً عند نقطة الالتقاء؟">استلمت الطرد</x-filament::button>
                @endif
                <x-filament::button wire:click="respondHandoff({{ $offer->id }}, false)">إلغاء العرض</x-filament::button>
            @endforeach
            @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
        </details>
    @endif
</x-filament::section>
</x-filament-widgets::widget>
