<x-filament-widgets::widget>
<x-filament::section heading="مراقبة التوصيل · أقدم 25 طلباً بلا مندوب أو تجاوزت 30 دقيقة">
    <div wire:poll.30s class="space-y-3">
        <x-filament::button wire:click="retry" wire:loading.attr="disabled">إعادة فحص الانتظار</x-filament::button>
        @forelse($orders as $order)
            <div style="border-bottom:1px solid #80808040;padding:10px 0">
                <a class="font-bold underline" href="{{ url('/admin/orders/'.$order->id.'/edit') }}">{{ $order->order_number }} · إدارة الإسناد</a>
                <p>{{ $order->vendor?->vendorProfile?->zone?->name }} ← {{ $order->deliveryZone?->name }} · {{ $order->created_at->diffForHumans() }}</p>
                <p>{{ $order->deliveryUser?->name ?? $order->waiting_reason ?? 'بانتظار الإسناد' }} · {{ $order::statusLabels()[$order->status] }}</p>
            </div>
        @empty
            <p>لا توجد طلبات متأخرة أو معلقة.</p>
        @endforelse
    </div>
</x-filament::section>
</x-filament-widgets::widget>
