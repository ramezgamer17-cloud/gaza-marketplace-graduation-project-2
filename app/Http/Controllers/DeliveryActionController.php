<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\DeliveryAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DeliveryActionController extends Controller
{
    public function __construct(
        protected DeliveryAssignment $assignment
    ) {}

    /**
     * قبول الطلب من قبل مدير شركة التوصيل.
     */
    public function acceptCompany(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        if ($order->isTerminal()) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'لا يمكن تعديل حالة طلب مكتمل أو ملغي.'], 422);
            }

            return back()->withErrors(['error' => 'لا يمكن تعديل حالة طلب مكتمل أو ملغي.']);
        }

        $user = $request->user();
        $company = $user->deliveryProfile?->company ?? $user->managedCompany;

        if (! $company || (int) $order->delivery_company_id !== (int) $company->id) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'غير مصرح لك بقبول هذا الطلب.'], 403);
            }

            return back()->withErrors(['error' => 'غير مصرح لك بقبول هذا الطلب.']);
        }

        abort_unless($this->assignment->acceptByCompany($order, $company), 409, 'تغير الإسناد أو حالة الطلب، حدّث الصفحة.');

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'تم قبول الطلب بنجاح من شركة التوصيل.',
                'order_id' => $order->id,
                'status' => $order->fresh()->status,
                'delivery_accepted_at' => $order->fresh()->delivery_accepted_at?->toISOString(),
            ]);
        }

        return back()->with('status', 'تم قبول الطلب بنجاح.');
    }

    /**
     * رفض الطلب من قبل شركة التوصيل وتحويله تلقائيًا للشركة أو المندوب التالي.
     */
    public function rejectCompany(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        if ($order->isTerminal()) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'لا يمكن تعديل حالة طلب مكتمل أو ملغي.'], 422);
            }

            return back()->withErrors(['error' => 'لا يمكن تعديل حالة طلب مكتمل أو ملغي.']);
        }

        $user = $request->user();
        $company = $user->deliveryProfile?->company ?? $user->managedCompany;

        if (! $company || (int) $order->delivery_company_id !== (int) $company->id) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'غير مصرح لك برفض هذا الطلب.'], 403);
            }

            return back()->withErrors(['error' => 'غير مصرح لك برفض هذا الطلب.']);
        }

        $reason = $request->input('reason', 'اعتذار عن الاستلام');
        abort_unless($this->assignment->rejectByCompany($order, $company, $reason), 409, 'تغير الإسناد أو حالة الطلب، حدّث الصفحة.');
        $fresh = $order->fresh(['deliveryCompany', 'deliveryUser']);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'تم رفض الطلب وجرى تعاقب الإسناد للبديل المناسب تلقائيًا.',
                'order_id' => $order->id,
                'next_company_id' => $fresh->delivery_company_id,
                'next_driver_id' => $fresh->delivery_user_id,
            ]);
        }

        return back()->with('status', 'تم رفض الطلب وتحويله تلقائيًا.');
    }

    /**
     * قبول الطلب من قبل مندوب التوصيل.
     */
    public function acceptDriver(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        if ($order->isTerminal()) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'لا يمكن تعديل حالة طلب مكتمل أو ملغي.'], 422);
            }

            return back()->withErrors(['error' => 'لا يمكن تعديل حالة طلب مكتمل أو ملغي.']);
        }

        $user = $request->user();

        if ((int) $order->delivery_user_id !== (int) $user->id) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'هذا الطلب غير مسند إليك.'], 403);
            }

            return back()->withErrors(['error' => 'هذا الطلب غير مسند إليك.']);
        }

        abort_unless($this->assignment->acceptByDriver($order, $user), 409, 'تغير الإسناد أو حالة الطلب، حدّث الصفحة.');

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'تم قبول الطلب للتوصيل بنجاح.',
                'order_id' => $order->id,
                'status' => $order->fresh()->status,
                'delivery_accepted_at' => $order->fresh()->delivery_accepted_at?->toISOString(),
            ]);
        }

        return back()->with('status', 'تم قبول مهمة التوصيل بنجاح.');
    }

    /**
     * رفض الطلب من قبل مندوب التوصيل وتحويله تلقائيًا للمندوب التالي.
     */
    public function rejectDriver(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        if ($order->isTerminal()) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'لا يمكن تعديل حالة طلب مكتمل أو ملغي.'], 422);
            }

            return back()->withErrors(['error' => 'لا يمكن تعديل حالة طلب مكتمل أو ملغي.']);
        }

        $user = $request->user();

        if ((int) $order->delivery_user_id !== (int) $user->id) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'هذا الطلب غير مسند إليك.'], 403);
            }

            return back()->withErrors(['error' => 'هذا الطلب غير مسند إليك.']);
        }

        $reason = $request->input('reason', 'المندوب غير متاح حاليًا');
        abort_unless($this->assignment->rejectByDriver($order, $user, $reason), 409, 'تغير الإسناد أو حالة الطلب، حدّث الصفحة.');
        $fresh = $order->fresh(['deliveryCompany', 'deliveryUser']);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'تم الاعتذار عن الطلب وجرى تحويله للبديل المناسب تلقائيًا.',
                'order_id' => $order->id,
                'next_driver_id' => $fresh->delivery_user_id,
            ]);
        }

        return back()->with('status', 'تم رفض مهمة التوصيل وتحويل الطلب لمندوب آخر.');
    }
}
