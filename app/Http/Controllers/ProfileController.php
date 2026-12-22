<?php

namespace App\Http\Controllers;

use App\Models\DeliveryCompany;
use App\Models\DeliveryProfile;
use App\Models\DeliveryZone;
use App\Models\RoleUpgradeRequest;
use App\Models\VendorProfile;
use App\Services\MediaOptimizationService;
use App\Services\AccountVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class ProfileController extends Controller
{
    public function show(): View
    {
        $user = auth()->user()->load(['vendorProfile', 'deliveryProfile.company', 'deliveryProfile.zone']);

        return view('profile.show', [
            'user' => $user,
            'ordersCount' => $user->orders()->count(),
            'favoritesCount' => $user->favorites()->count(),
            'regions' => DeliveryZone::query()->regions()->with('children')->get(),
            'companies' => DeliveryCompany::query()->where('is_active', true)->orderBy('name')->get(),
            'storeTypes' => VendorProfile::storeTypes(),
            'roleUpgradeRequests' => RoleUpgradeRequest::query()
                ->where('user_id', $user->id)
                ->latest()
                ->get(),
        ]);
    }

    public function update(Request $request, MediaOptimizationService $media): RedirectResponse
    {
        $user = $request->user();
        $limit = config('media.image.profile_upload_mb');
        $imageRules = ['bail', 'nullable', 'image', 'max:'.($limit * 1024)];

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'avatar' => $imageRules,
            'cover' => $imageRules,
        ], [
            'image' => 'ملف :attribute غير صالح. اختر صورة بصيغة JPG أو PNG أو WebP أو GIF أو BMP.',
            'avatar.max' => "حجم الصورة الشخصية يجب ألا يتجاوز {$limit} ميغابايت.",
            'cover.max' => "حجم صورة الغلاف يجب ألا يتجاوز {$limit} ميغابايت.",
            'uploaded' => 'تعذّر رفع :attribute. يرجى اختيار الصورة من جديد.',
        ], [
            'name' => 'الاسم',
            'phone' => 'رقم الجوال',
            'address' => 'العنوان',
            'avatar' => 'الصورة الشخصية',
            'cover' => 'صورة الغلاف',
        ]);

        $disk = Storage::disk('public');
        $newImages = [];
        $oldImages = [];
        unset($validated['avatar'], $validated['cover']);

        try {
            foreach (['avatar' => 'avatars', 'cover' => 'covers'] as $field => $directory) {
                if (! $request->hasFile($field)) {
                    continue;
                }

                $path = $media->storeOptimizedImage($request->file($field), $directory, $field, 'public');
                if (! $path || ! $disk->exists($path) || ! $disk->size($path)) {
                    throw ValidationException::withMessages([$field => 'تعذّر حفظ الصورة. لم تتغيّر بياناتك.']);
                }

                $newImages[$field] = $path;
                if ($user->$field && ! str_contains($user->$field, '://')) {
                    $oldImages[] = $user->$field;
                }
            }

            if (! $user->update($validated + $newImages)) {
                throw ValidationException::withMessages(['name' => 'تعذّر تحديث بيانات الحساب.']);
            }
        } catch (\Throwable $exception) {
            $disk->delete(array_values($newImages));
            throw $exception;
        }

        $disk->delete(array_diff($oldImages, $newImages));

        return back()->with('status', 'تم تحديث بياناتك بنجاح.');
    }

    /**
     * إكمال بيانات الحساب: التحول إلى بائع أو مندوب/مدير شركة توصيل،
     * أو استكمال بيانات الملف الموجود.
     */
    public function complete(Request $request, AccountVerificationService $verification): RedirectResponse
    {
        $user = auth()->user();

        $validated = $request->validate([
            'account_type' => ['required', 'in:vendor,delivery'],

            'store_name' => ['required_if:account_type,vendor', 'nullable', 'string', 'max:255'],
            'store_type' => ['required_if:account_type,vendor', 'nullable', 'string', 'max:50'],
            'address' => ['required_if:account_type,vendor', 'nullable', 'string', 'max:255'],

            'delivery_type' => ['required_if:account_type,delivery', 'nullable', 'in:driver,manager'],
            'company_id' => ['nullable', 'exists:delivery_companies,id'],
            'company_name' => ['nullable', 'string', 'max:255'],

            'zone_id' => ['required', Rule::exists('delivery_zones', 'id')->whereNull('parent_id')->where('is_active', true)],
            'area_id' => ['nullable', Rule::exists('delivery_zones', 'id')->where('parent_id', $request->input('zone_id'))->where('is_active', true)],
            'identity_document' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], [
            'account_type' => 'نوع الحساب',
            'store_name' => 'اسم المتجر',
            'store_type' => 'نوع المتجر',
            'address' => 'العنوان',
            'zone_id' => 'المنطقة',
            'area_id' => 'الحي',
            'delivery_type' => 'نوع حساب التوصيل',
            'company_name' => 'اسم الشركة',
        ]);

        // مدير الشركة يجب أن يحدد شركة قائمة أو اسم شركة جديدة
        if (
            $validated['account_type'] === 'delivery'
            && ($validated['delivery_type'] ?? null) === 'manager'
            && blank($validated['company_name'] ?? null)
            && blank($validated['company_id'] ?? null)
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'company_name' => 'اسم الشركة مطلوب عند اختيار «مدير شركة».',
            ]);
        }

        DB::transaction(function () use ($user, $validated, $request, $verification) {
            if ($validated['account_type'] === 'vendor') {
                Role::firstOrCreate(['name' => 'vendor', 'guard_name' => 'web']);

                if (! $user->hasRole('vendor')) {
                    $user->assignRole('vendor');
                }

                $existingProfile = $user->vendorProfile;
                $storeTypeChanged = $existingProfile && $existingProfile->store_type !== $validated['store_type'];

                VendorProfile::updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'store_name' => $validated['store_name'],
                        'store_type' => $validated['store_type'],
                        'zone_id' => $validated['zone_id'],
                        'area_id' => $validated['area_id'] ?? null,
                        'address' => $validated['address'] ?? null,
                        'phone' => $user->phone,
                        'is_active' => $storeTypeChanged ? false : ($existingProfile?->is_active ?? false),
                    ]
                );

                $verification->submit($user, 'vendor', [
                    'store_name' => $validated['store_name'],
                    'store_type' => $validated['store_type'],
                    'address' => $validated['address'],
                    'zone_id' => $validated['zone_id'],
                    'area_id' => $validated['area_id'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ], $request->file('identity_document'), ! ($existingProfile?->is_active && ! $storeTypeChanged));

                return;
            }

            $roleName = ($validated['delivery_type'] ?? null) === 'manager' ? 'delivery_manager' : 'delivery';
            $otherRole = $roleName === 'delivery_manager' ? 'delivery' : 'delivery_manager';

            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

            if (! $user->hasRole($roleName)) {
                $user->assignRole($roleName);
            }

            if ($user->hasRole($otherRole)) {
                $user->removeRole($otherRole);
            }

            $companyId = $validated['company_id'] ?? null;

            if ($validated['delivery_type'] === 'manager' && filled($validated['company_name'] ?? null)) {
                $company = DeliveryCompany::firstOrCreate(
                    ['name' => $validated['company_name']],
                    [
                        'manager_id' => $user->id,
                        'zone_id' => $validated['zone_id'],
                        'is_active' => false,
                    ]
                );

                $companyId = $company->id;
            }

            DeliveryProfile::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'company_id' => $companyId,
                    'type' => $validated['delivery_type'],
                    'zone_id' => $validated['zone_id'],
                    'address' => $user->address,
                    'is_active' => $user->deliveryProfile?->is_active ?? false,
                ]
            );
            $verification->submit($user, $roleName, [
                'company_id' => $companyId,
                'company_name' => $validated['company_name'] ?? null,
                'zone_id' => $validated['zone_id'],
                'address' => $user->address,
                'notes' => $validated['notes'] ?? null,
            ], $request->file('identity_document'), ! ($user->deliveryProfile?->is_active ?? false));
        });

        return redirect()->route('profile.show')->with('status', 'تم حفظ بيانات الحساب. ستُراجعها الإدارة للتفعيل.');
    }

    /**
     * تحديث كلمة المرور مع التحقق من كلمة المرور الحالية والتشفير الآمن.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ], [], [
            'current_password' => 'كلمة المرور الحالية',
            'password' => 'كلمة المرور الجديدة',
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('status', 'تم تغيير كلمة المرور بنجاح وبأمان.');
    }
}
