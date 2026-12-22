<?php

namespace Tests\Feature;

use App\Models\DeliveryRate;
use App\Models\DeliveryZone;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorProfile;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccessAndStoreHoursTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_verification_and_single_use_reset(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $this->get('/forgot-password')->assertOk();
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');
        $reset = Notification::sent($user, ResetPassword::class)->sole();
        $this->get($reset->toMail($user)->actionUrl)->assertOk();
        $data = ['email' => $user->email, 'token' => $reset->token, 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'];
        $this->post('/reset-password', $data)->assertRedirect('/login');
        $this->assertTrue(Hash::check($data['password'], $user->refresh()->password));
        $this->post('/reset-password', $data)->assertSessionHasErrors('email');
        $this->actingAs($user)->post(route('verification.send'));
        $url = Notification::sent($user, VerifyEmail::class)->sole()->toMail($user)->actionUrl;
        $this->get($url.'&changed=1')->assertForbidden();
        $this->get($url)->assertRedirect('/account');
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
    }

    public function test_gaza_closing_boundary_blocks_add_increase_and_checkout_but_allows_removal(): void
    {
        $zone = DeliveryZone::create(['name' => 'غزة', 'slug' => 'gaza']);
        DeliveryRate::create(['customer_zone_id' => $zone->id, 'vendor_zone_id' => $zone->id, 'fee' => 5]);
        $seller = User::factory()->create();
        $shop = VendorProfile::create(['user_id' => $seller->id, 'store_name' => 'متجر', 'store_type' => 'supermarket', 'is_active' => true, 'zone_id' => $zone->id, 'opens_at' => '08:00', 'closes_at' => '20:00']);
        $product = Product::create(['user_id' => $seller->id, 'name' => 'منتج', 'price' => 10, 'stock' => 10, 'is_active' => true]);
        $user = User::factory()->create();
        $this->travelTo(Carbon::parse('2026-12-20 08:00', 'Asia/Gaza')->utc());
        $this->actingAs($user)->postJson(route('cart.add', $product))->assertOk();
        $item = $user->cart->items()->sole();
        $this->travelTo(Carbon::parse('2026-12-20 20:00', 'Asia/Gaza')->utc());
        $this->postJson(route('cart.add', $product))->assertStatus(422)->assertJsonPath('ok', false);
        $this->patchJson(route('cart.update', $item), ['quantity' => 2])->assertStatus(422);
        $this->post(route('checkout.store'), ['customer_name' => 'زبون', 'customer_phone' => '0599000000', 'delivery_zone_id' => $zone->id, 'shipping_address' => 'غزة - الشمال', 'payment_method' => 'jawwal_pay'])->assertSessionHas('error', fn ($error) => str_contains($error, 'مغلق'));
        $this->assertDatabaseCount('orders', 0);
        $this->patchJson(route('cart.update', $item), ['quantity' => 0])->assertOk();
        $this->assertModelMissing($item);
        $shop->fill(['opens_at' => '20:00', 'closes_at' => '02:00']);
        $this->assertTrue($shop->isOpenNow());
        $this->travel(5)->hours();
        $this->assertTrue($shop->isOpenNow());
        $this->travel(1)->hours();
        $this->assertFalse($shop->isOpenNow());
    }
}
