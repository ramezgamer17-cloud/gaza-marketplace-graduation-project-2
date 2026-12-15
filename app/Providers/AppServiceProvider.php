<?php

namespace App\Providers;

use App\Events\OrderReadyForPickupEvent;
use App\Listeners\DispatchReadyOrderListener;
use App\Models\Conversation;
use App\Models\Order;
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
use Illuminate\Contracts\View\View;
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

        Event::listen(OrderReadyForPickupEvent::class, DispatchReadyOrderListener::class);

        FilamentView::registerRenderHook(
            PanelsRenderHook::USER_MENU_PROFILE_BEFORE,
            fn (): View => view('filament.partials.topbar-identity'),
        );
    }
}
