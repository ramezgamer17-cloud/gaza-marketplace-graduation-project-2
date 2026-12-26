<?php

use App\Http\Controllers\Auth\AccountAccessController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordCodeController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DeliveryActionController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\RoleUpgradeController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\StoreEngagementController;
use App\Http\Controllers\StoreManagementController;
use App\Http\Controllers\StoryController;
use App\Http\Controllers\UserProfileController;
use App\Models\Message;
use App\Models\RoleUpgradeRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// Serve the mounted public disk directly on hosts without working storage symlinks.
Route::get('/media/public/{path}', function (string $path) {
    abort_if(str_contains($path, '..') || str_contains($path, '\\') || str_contains($path, "\0"), 404);
    abort_unless(preg_match('~^(avatars|covers|products|categories|sections|vendors|delivery/companies|site|demo|stories)/(?!.*(?:^|/)raw(?:/|$))[a-zA-Z0-9_./-]+\.(webp|jpe?g|png|gif|mp4|webm)$~i', $path), 404);
    $disk = Storage::disk('public');
    abort_unless($disk->exists($path), 404);

    return response()->file($disk->path($path), [
        'X-Content-Type-Options' => 'nosniff',
        'Cache-Control' => 'public, max-age=3600',
    ]);
})->where('path', '.+')->name('media.public');

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/search', [HomeController::class, 'search'])->name('search');
Route::get('/api/search/suggestions', [HomeController::class, 'suggestions'])->name('search.suggestions');
Route::get('/stores', [StoreController::class, 'index'])->name('stores.index');
Route::get('/store/{vendorProfile:slug}', [StoreController::class, 'show'])->name('stores.show');
Route::get('/users/{user}', [UserProfileController::class, 'show'])->name('users.show');
Route::post('/stories/{story}/view', [StoryController::class, 'markViewed'])->name('stories.view');
Route::post('/api/media/webhook', [StoryController::class, 'webhook'])->name('media.webhook');

Route::redirect('/admin/login', '/login');
Route::redirect('/vendor/login', '/login');
Route::redirect('/delivery/login', '/login');
Route::redirect('/company/login', '/login');

Route::middleware('guest')->group(function () {
    Route::view('/forgot-password', 'auth.recovery')->name('password.request');
    Route::post('/forgot-password', [PasswordCodeController::class, 'send'])->middleware('throttle:5,1,recovery')->name('password.email');
    Route::get('/reset-password/code', [PasswordCodeController::class, 'form'])->name('password.code');
    Route::post('/reset-password/code', [PasswordCodeController::class, 'reset'])->middleware('throttle:8,1,reset-code')->name('password.update-code');
    Route::post('/reset-password/code/resend', [PasswordCodeController::class, 'resend'])->middleware('throttle:5,1,resend-code')->name('password.resend-code');
    Route::get('/reset-password/{token}', [AccountAccessController::class, 'form'])->name('password.reset');
    Route::post('/reset-password', [AccountAccessController::class, 'reset'])->middleware('throttle:8,1,reset')->name('password.update');
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->name('register.store');

    Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/messages/{message}/attachment', function (Message $message) {
        Gate::authorize('view', $message->conversation);
        abort_unless($message->attachment_path, 404);
        $diskName = $message->attachment_disk ?: 'public';
        abort_unless(in_array($diskName, ['local', 'public'], true), 404);
        $disk = Storage::disk($diskName);
        abort_unless($disk->exists($message->attachment_path), 404);

        return $disk->response($message->attachment_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    })->name('messages.attachment');
    Route::get('/admin/role-requests/{roleUpgradeRequest}/document', function (RoleUpgradeRequest $roleUpgradeRequest) {
        abort_unless(auth()->user()->hasRole('admin'), 403);
        $path = $roleUpgradeRequest->identity_document;
        abort_unless($path, 404);
        $disk = Storage::disk($roleUpgradeRequest->identity_document_disk ?: 'public');
        abort_unless($disk->exists($path), 404);

        return $disk->download($path, null, ['Cache-Control' => 'private, no-store']);
    })->name('admin.role-requests.document');
    Route::redirect('/email/verify', '/account')->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [AccountAccessController::class, 'verify'])->middleware('signed')->name('verification.verify');
    Route::post('/email/verification-notification', [AccountAccessController::class, 'resend'])->middleware('throttle:3,1,verify')->name('verification.send');
    Route::view('/pending', 'auth.pending')->name('pending');

    Route::get('/account', [ProfileController::class, 'show'])->name('profile.show');
    Route::post('/account/push', [PushSubscriptionController::class, 'store'])->middleware('throttle:15,1,push-store')->name('push.store');
    Route::delete('/account/push', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');
    Route::post('/account/push/test', [PushSubscriptionController::class, 'test'])->middleware('throttle:3,1,push-test')->name('push.test');
    Route::post('/account', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/account/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('/account/complete', [ProfileController::class, 'complete'])->name('profile.complete');
    Route::post('/account/role-requests', [RoleUpgradeController::class, 'store'])->name('profile.role-requests.store');

    Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
    Route::post('/cart/add/{product}', [CartController::class, 'add'])->name('cart.add');
    Route::patch('/cart/item/{item}', [CartController::class, 'update'])->name('cart.update');
    Route::delete('/cart/item/{item}', [CartController::class, 'remove'])->name('cart.remove');
    Route::post('/cart/item/{item}/remove', [CartController::class, 'remove'])->name('cart.remove.post');
    Route::delete('/cart', [CartController::class, 'clear'])->name('cart.clear');

    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::get('/checkout/fees', [CheckoutController::class, 'fees'])->name('checkout.fees');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');

    Route::get('/my-bills/count', [OrderController::class, 'billCount'])->name('orders.bills.count');
    Route::get('/my-bills', [OrderController::class, 'bills'])->name('orders.bills');
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order}/cancel-pickup', [OrderController::class, 'cancelPickup'])->name('orders.cancel-pickup');
    Route::get('/orders/{order}/tracking', [OrderController::class, 'tracking'])->name('orders.tracking');
    Route::get('/orders/{order}/status', [OrderController::class, 'status'])->name('orders.status');
    Route::post('/orders/{order}/confirm-receipt', [OrderController::class, 'confirmReceipt'])->name('orders.confirm-receipt');

    Route::get('/orders/{order}/pay', [PaymentController::class, 'show'])->name('payment.show');
    Route::post('/orders/{order}/pay', [PaymentController::class, 'sendCode'])->name('payment.send');
    Route::get('/orders/{order}/pay/verify', [PaymentController::class, 'verifyForm'])->name('payment.verify');
    Route::post('/orders/{order}/pay/verify', [PaymentController::class, 'verify'])->name('payment.verify.submit');

    Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');
    Route::post('/watch/{product}', [FavoriteController::class, 'watch'])->middleware('throttle:30,1')->name('stock.watch');
    Route::post('/favorites/{product}', [FavoriteController::class, 'toggle'])->name('favorites.toggle');

    Route::post('/store/{vendorProfile:slug}/manage', StoreManagementController::class)->middleware('throttle:30,1')->name('stores.manage');
    Route::post('/store/{vendorProfile}/favorite', [StoreEngagementController::class, 'toggleFavorite'])->name('stores.favorite');
    Route::post('/store/{vendorProfile}/rate', [StoreEngagementController::class, 'rate'])->name('stores.rate');
    Route::post('/api/media/presign', [StoryController::class, 'presign'])->name('media.presign');

    // مسارات قبول ورفض التوصيل التفاعلية (AJAX & Form)
    Route::post('/company/orders/{order}/accept', [DeliveryActionController::class, 'acceptCompany'])->name('company.orders.accept');
    Route::post('/company/orders/{order}/reject', [DeliveryActionController::class, 'rejectCompany'])->name('company.orders.reject');
    Route::post('/delivery/orders/{order}/accept', [DeliveryActionController::class, 'acceptDriver'])->name('delivery.orders.accept');
    Route::post('/delivery/orders/{order}/reject', [DeliveryActionController::class, 'rejectDriver'])->name('delivery.orders.reject');
});
