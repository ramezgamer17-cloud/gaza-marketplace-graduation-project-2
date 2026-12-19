<?php

namespace App\Providers;

use App\Models\Conversation;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Models\Story;
use App\Models\Supplier;
use App\Models\VendorPurchase;
use App\Policies\ConversationPolicy;
use App\Policies\OrderPolicy;
use App\Policies\StoryPolicy;
use App\Policies\SupplierPolicy;
use App\Policies\VendorPurchasePolicy;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(Conversation::class, ConversationPolicy::class);
        Gate::policy(Story::class, StoryPolicy::class);
        Gate::policy(Supplier::class, SupplierPolicy::class);
        Gate::policy(VendorPurchase::class, VendorPurchasePolicy::class);

        Event::listen([Login::class, Logout::class], function (Login|Logout $event) {
            $id = request()->cookie(PushSubscription::COOKIE);
            if (! $id || ! $event->user) {
                return;
            }

            // A shared browser must stop receiving the previous account's orders.
            $deleted = PushSubscription::whereKey($id)
                ->where('user_id', $event instanceof Logout ? '=' : '!=', $event->user->id)->delete();
            if ($deleted || $event instanceof Logout) {
                Cookie::queue(Cookie::forget(PushSubscription::COOKIE));
            }
        });

        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn (): View => view('partials.web-app'),
        );

        FilamentView::registerRenderHook(
            PanelsRenderHook::CONTENT_START,
            fn (): View|string => request()->routeIs('filament.*.pages.dashboard') ? view('partials.order-push') : '',
        );

        FilamentView::registerRenderHook(
            PanelsRenderHook::BODY_END,
            fn (): View => view('partials.order-alerts'),
        );

        FilamentView::registerRenderHook(
            PanelsRenderHook::USER_MENU_PROFILE_BEFORE,
            fn (): View => view('filament.partials.topbar-identity'),
        );
    }
}
