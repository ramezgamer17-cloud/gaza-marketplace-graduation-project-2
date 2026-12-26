<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderStateMachine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function cancelPickup(Order $order): RedirectResponse
    {
        DB::transaction(function () use ($order) {
            $current = Order::lockForUpdate()->findOrFail($order->id);
            abort_unless($current->user_id === auth()->id() && ($current->isPickup() || $current->awaitsPayment()), 403);
            abort_unless($current->status === Order::STATUS_PENDING && $current->payment_status === 'unpaid', 409);
            app(OrderStateMachine::class)->transition($current, Order::STATUS_CANCELLED);
        }, 3);

        return back()->with('status', 'تم إلغاء الحجز وإعادة الكمية للمخزون');
    }

    public function index(): View
    {
        $orders = Order::released()
            ->where('user_id', auth()->id())
            ->with(['vendor.vendorProfile', 'items'])
            ->latest()
            ->paginate(10);

        return view('orders.index', compact('orders'));
    }

    public function billCount(): JsonResponse
    {
        return response()->json(['count' => auth()->user()->orders()->awaitingPayment()->count()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function bills(): View
    {
        $bills = Order::where('user_id', auth()->id())->with('vendor.vendorProfile')->latest()->paginate(12);

        return view('orders.bills', compact('bills'));
    }

    public function show(Order $order): View|RedirectResponse
    {
        abort_unless($order->user_id === auth()->id(), 403);
        if ($order->awaitsPayment()) {
            return redirect()->route('orders.bills');
        }

        $order->load(['items', 'vendor.vendorProfile', 'deliveryUser']);

        return view('orders.invoice', compact('order'));
    }

    public function tracking(Order $order): View|RedirectResponse
    {
        abort_unless($order->user_id === auth()->id(), 403);
        if ($order->awaitsPayment()) {
            return redirect()->route('orders.bills');
        }

        $order->load(['items', 'vendor.vendorProfile', 'deliveryUser', 'deliveryCompany', 'deliveryZone']);

        return view('orders.tracking', compact('order'));
    }

    /**
     * حالة الطلب الحالية (تُستخدم للتحديث المباشر بدون إعادة تحميل).
     */
    public function status(Order $order): JsonResponse
    {
        abort_unless($order->user_id === auth()->id(), 403);
        abort_if($order->awaitsPayment(), 409);

        $order->load(['deliveryUser', 'deliveryCompany']);

        $keys = [
            Order::STATUS_PENDING_CONFIRMATION,
            Order::STATUS_CONFIRMED,
            Order::STATUS_PREPARING,
            Order::STATUS_READY_FOR_PICKUP,
            Order::STATUS_ASSIGNED,
            Order::STATUS_OUT_FOR_DELIVERY,
            Order::STATUS_DELIVERED,
        ];
        if ($order->isPickup()) {
            $keys = array_values(array_diff($keys, [Order::STATUS_ASSIGNED, Order::STATUS_SHIPPED]));
        }
        $index = array_search($order->status, $keys, true);

        return response()->json([
            'status' => $order->status,
            'label' => Order::statusLabels()[$order->status] ?? $order->status,
            'index' => $index === false ? 0 : $index,
            'cancelled' => $order->status === Order::STATUS_CANCELLED,
            'updated_at' => $order->updated_at?->format('Y-m-d H:i'),
            'driver_id' => $order->delivery_user_id,
            'driver' => $order->deliveryUser?->name,
            'driver_phone' => $order->deliveryUser?->phone,
            'company' => $order->deliveryCompany?->name,
            'customer_confirmed' => $order->customer_confirmed_at !== null,
        ]);
    }

    public function confirmReceipt(Order $order): RedirectResponse
    {
        abort_unless((int) $order->user_id === (int) auth()->id(), 403);

        if ($order->status !== Order::STATUS_DELIVERED) {
            return back()->with('error', 'لا يمكن تأكيد الاستلام قبل توصيل الطلب.');
        }

        $order->update([
            'customer_confirmed_at' => $order->customer_confirmed_at ?? now(),
        ]);

        return back()->with('status', 'تم تأكيد استلام الطلب بنجاح. شكراً لتسوقك معنا!');
    }
}
