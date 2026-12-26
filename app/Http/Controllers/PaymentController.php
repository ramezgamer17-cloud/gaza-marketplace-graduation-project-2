<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\CheckoutService;
use App\Services\ProcurementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function show(Order $order): View
    {
        $this->authorizeOwner($order);

        return view('payment.show', compact('order'));
    }

    public function sendCode(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOwner($order);
        abort_unless($order->awaitsPayment(), 409);

        $validated = $request->validate([
            'payment_phone' => ['required', 'regex:/^05\d{8}$/'],
        ], [
            'payment_phone.regex' => 'رقم محفظة جوال بي يجب أن يكون 10 أرقام ويبدأ بـ 05.',
        ], [
            'payment_phone' => 'رقم المحفظة',
        ]);

        // رمز تجريبي ثابت مرتبط بالطلب (وليس عشوائيًا)
        $code = str_pad((string) (1000 + (($order->id * 37) % 9000)), 4, '0', STR_PAD_LEFT);

        $order->update([
            'payment_phone' => $validated['payment_phone'],
            'payment_code' => $code,
            'payment_method' => 'jawwal_pay',
        ]);

        return redirect()
            ->route('payment.verify', $order)
            ->with('test_code', $code);
    }

    public function verifyForm(Order $order): View
    {
        $this->authorizeOwner($order);

        return view('payment.verify', compact('order'));
    }

    public function verify(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOwner($order);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:10'],
        ], [], ['code' => 'رمز التحقق']);

        if (! $order->payment_code || $validated['code'] !== $order->payment_code) {
            return back()->withErrors(['code' => 'رمز التحقق غير صحيح.']);
        }

        DB::transaction(function () use ($order, $validated) {
            $locked = Order::lockForUpdate()->findOrFail($order->id);
            abort_if($locked->isTerminal() || ! $locked->awaitsPayment() || $locked->payment_code !== $validated['code'], 409);
            $locked->update([
                'payment_status' => 'paid',
                'status' => $locked->status === Order::STATUS_PENDING ? Order::STATUS_CONFIRMED : $locked->status,
                'payment_reference' => 'JPAY-'.$locked->order_number,
                'payment_code' => null,
            ]);
            foreach ($locked->items as $item) {
                app(ProcurementService::class)->recordSaleMovement($locked, $item);
            }
            app(CheckoutService::class)->releaseOrder($locked);
        }, 3);

        // إن كانت هناك فواتير أخرى من نفس الطلب، انتقل لدفعها
        $pendingIds = collect($request->session()->get('checkout_orders', []))
            ->reject(fn ($id) => (int) $id === $order->id)
            ->values();

        $next = Order::query()
            ->where('user_id', $order->user_id)
            ->whereIn('id', $pendingIds)
            ->where('payment_method', 'jawwal_pay')
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->where('payment_status', '!=', 'paid')
            ->orderBy('id')
            ->first();

        if ($next) {
            $pending = $pendingIds->reject(fn ($id) => (int) $id === $next->id)->values();
            $request->session()->put('checkout_orders', $pending->all());

            return redirect()
                ->route('payment.show', $next)
                ->with('status', 'تم دفع الفاتورة الأولى. أكمل دفع الفاتورة التالية.');
        }

        $request->session()->forget('checkout_orders');

        return redirect()
            ->route('orders.index')
            ->with('status', 'تم الدفع بنجاح — طلبك مؤكد وقيد التنفيذ.');
    }

    protected function authorizeOwner(Order $order): void
    {
        abort_unless($order->user_id === auth()->id(), 403);
        abort_unless(app()->environment('local', 'testing'), 503, 'الدفع الإلكتروني غير متصل بمزوّد الدفع.');
        abort_if($order->status === Order::STATUS_CANCELLED, 409);
    }
}
