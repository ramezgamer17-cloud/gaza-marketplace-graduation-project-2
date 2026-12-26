@extends('layouts.app')
@section('title', 'فواتيري')
@section('content')
<h1 class="mb-4 text-xl font-bold">فواتيري</h1>
@forelse($bills as $bill)
    <article class="panel mb-3 flex flex-wrap items-center justify-between gap-3 p-4">
        <div>
            <strong>{{ $bill->order_number }} · {{ $bill->vendor?->vendorProfile?->store_name }}</strong>
            <p>{{ \App\Support\Money::format($bill->total) }}</p>
            <p>{{ $bill->status === 'cancelled' ? 'ملغاة' : match ($bill->payment_status) { 'paid' => 'مدفوعة', 'refunded' => 'مستردة', default => $bill->awaitsPayment() ? 'بانتظار الدفع' : 'الدفع عند الاستلام' } }}</p>
        </div>
        @if($bill->awaitsPayment() && !$bill->isTerminal())
            <a class="btn-green" href="{{ route('payment.show', $bill) }}">إكمال الدفع</a>
            <form method="POST" action="{{ route('orders.cancel-pickup', $bill) }}" onsubmit="return confirm('إلغاء هذه الفاتورة؟')">
                @csrf
                <button type="submit" class="underline">إلغاء الفاتورة</button>
            </form>
        @elseif(!$bill->awaitsPayment())
            <a href="{{ route('orders.show', $bill) }}" class="underline">عرض الفاتورة</a>
        @endif
    </article>
@empty
    <p>لا توجد فواتير بعد.</p>
@endforelse
{{ $bills->links() }}
@endsection
