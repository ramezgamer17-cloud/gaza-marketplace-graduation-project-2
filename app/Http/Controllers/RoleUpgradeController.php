<?php

namespace App\Http\Controllers;

use App\Models\RoleUpgradeRequest;
use App\Services\ChatService;
use App\Services\MediaOptimizationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RoleUpgradeController extends Controller
{
    public function store(Request $request, MediaOptimizationService $media, ChatService $chat): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'requested_role' => ['required', 'in:vendor,delivery,delivery_manager'],
            'store_name' => ['required_if:requested_role,vendor', 'nullable', 'string', 'max:255'],
            'store_type' => ['required_if:requested_role,vendor', 'nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'zone_id' => ['nullable', 'exists:delivery_zones,id'],
            'area_id' => ['nullable', 'exists:delivery_zones,id'],
            'company_id' => ['nullable', 'exists:delivery_companies,id'],
            'company_name' => ['required_if:requested_role,delivery_manager', 'nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'identity_document' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ]);

        $hasOpenRequest = RoleUpgradeRequest::query()
            ->where('user_id', $user->id)
            ->where('requested_role', $validated['requested_role'])
            ->whereIn('status', [RoleUpgradeRequest::STATUS_PENDING, RoleUpgradeRequest::STATUS_UNDER_REVIEW])
            ->exists();

        if ($hasOpenRequest) {
            return back()->with('error', 'لديك طلب ترقية قيد المراجعة لنفس الصلاحية بالفعل.');
        }

        $docPath = null;
        if ($request->hasFile('identity_document')) {
            $file = $request->file('identity_document');
            if (str_starts_with((string) $file->getMimeType(), 'image/')) {
                $docPath = $media->storeOptimizedImage($file, 'verification-docs', 'document', 'local');
            } else {
                $docPath = $file->store('verification-docs', 'local');
            }
        }

        $upgradeRequest = RoleUpgradeRequest::create([
            'user_id' => $user->id,
            'requested_role' => $validated['requested_role'],
            'status' => RoleUpgradeRequest::STATUS_PENDING,
            'payload' => [
                'store_name' => $validated['store_name'] ?? null,
                'store_type' => $validated['store_type'] ?? null,
                'address' => $validated['address'] ?? $user->address,
                'zone_id' => $validated['zone_id'] ?? null,
                'area_id' => $validated['area_id'] ?? null,
                'company_id' => $validated['company_id'] ?? null,
                'company_name' => $validated['company_name'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ],
            'identity_document' => $docPath,
            'identity_document_disk' => $docPath ? 'local' : null,
        ]);

        try {
            $conversation = $chat->openAdminSupport($user);
            $conversation->update(['role_upgrade_request_id' => $upgradeRequest->id]);
        } catch (\Throwable) {
            // لا نوقف الطلب إذا لم يتوفر حساب مدير في بيئة الاختبار
        }

        return back()->with('status', 'تم إرسال طلب ترقية الحساب بنجاح وهو الآن بانتظار مراجعة الإدارة.');
    }
}
