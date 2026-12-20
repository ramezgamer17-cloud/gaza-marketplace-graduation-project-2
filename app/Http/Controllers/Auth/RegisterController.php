<?php

namespace App\Http\Controllers\Auth;

use App\Models\DeliveryCompany;
use App\Models\DeliveryZone;
use App\Models\User;
use App\Models\VendorProfile;
use App\Support\RoleHome;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register', [
            'storeTypes' => VendorProfile::storeTypes(),
            'regions' => DeliveryZone::query()->regions()->with('children')->get(),
            'companies' => DeliveryCompany::query()->where('is_active', true)->orderBy('name')->get(),
            'googleEnabled' => filled(config('services.google.client_id')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'account_type' => ['required', 'in:customer,vendor'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'confirmed', Password::min(8)],

            // العنوان: إجباري للبائع، اختياري للزبون
            'address' => ['required_if:account_type,vendor', 'nullable', 'string', 'max:255'],

            // بيانات المتجر (بائع)
            'store_name' => ['required_if:account_type,vendor', 'nullable', 'string', 'max:255'],
            'store_type' => ['required_if:account_type,vendor', 'nullable', 'string', 'max:50'],
            'zone_id' => ['required_if:account_type,vendor', 'nullable', 'exists:delivery_zones,id'],
            'area_id' => ['required_if:account_type,vendor', 'nullable', 'exists:delivery_zones,id'],
        ], [], [
            'name' => 'الاسم',
            'email' => 'البريد الإلكتروني',
            'phone' => 'رقم الجوال',
            'password' => 'كلمة المرور',
            'store_name' => 'اسم المتجر',
            'store_type' => 'نوع المتجر',
            'address' => 'العنوان',
            'account_type' => 'نوع الحساب',
            'zone_id' => 'المنطقة',
            'area_id' => 'الحي',
        ]);

        $type = $validated['account_type'];

        $user = DB::transaction(function () use ($validated, $type) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'address' => $validated['address'] ?? null,
                'password' => Hash::make($validated['password']),
                'is_active' => true,
            ]);

            Role::firstOrCreate(['name' => $type, 'guard_name' => 'web']);
            $user->assignRole($type);

            if ($type === 'vendor') {
                VendorProfile::create([
                    'user_id' => $user->id,
                    'store_name' => $validated['store_name'],
                    'store_type' => $validated['store_type'],
                    'phone' => $validated['phone'] ?? null,
                    'address' => $validated['address'] ?? null,
                    'zone_id' => $validated['zone_id'] ?? null,
                    'area_id' => $validated['area_id'] ?? null,
                    'is_active' => false,
                ]);
            }

            return $user;
        });

        Auth::login($user);
        try {
            event(new Registered($user));
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->route('profile.show')->with('error', 'تم إنشاء الحساب. تعذّر إرسال رابط التحقق، حاول مجددًا من حسابك.');
        }
        $request->session()->regenerate();

        $message = $type === 'vendor'
            ? 'تم إنشاء حساب البائع. متجرك بانتظار موافقة الإدارة قبل ظهوره في السوق.'
            : 'أهلًا بك في سوق غزة! تم إنشاء حسابك بنجاح.';

        return redirect()->to(RoleHome::url($user))->with('status', $message);
    }
}
