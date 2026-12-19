<?php

namespace Tests\Feature;

use App\Jobs\SendWebPush;
use App\Models\DeliveryCompany;
use App\Models\DeliveryProfile;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use App\Services\DeliveryAssignment;
use App\Services\WebPushSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OrderWebPushTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['webpush.public_key' => 'public-key', 'webpush.private_key' => 'secret-key', 'webpush.queue' => 'webpush']);
        Queue::fake([SendWebPush::class]);
    }

    private function user(string $role = 'vendor'): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']));

        return $user;
    }

    private function subscription(string $name = 'phone'): array
    {
        return [
            'endpoint' => 'https://fcm.googleapis.com/wp/'.$name,
            'keys' => ['p256dh' => 'B'.str_repeat('a', 86), 'auth' => str_repeat('b', 22)],
        ];
    }

    private function subscribe(User $user, string $name): PushSubscription
    {
        $response = $this->actingAs($user)->postJson(route('push.store'), $this->subscription($name));
        $response->assertOk()->assertCookie(PushSubscription::COOKIE);

        return PushSubscription::findOrFail($response->getCookie(PushSubscription::COOKIE)->getValue());
    }

    public function test_subscription_is_private_per_device_and_can_be_tested_and_revoked(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get('/account')->assertOk()
            ->assertSee('إشعارات الطلبات على هذا الجهاز')->assertSee('public-key')->assertDontSee('secret-key');
        $phone = $this->subscribe($user, 'phone');
        $this->assertSame($phone->id, $this->subscribe($user, 'phone')->id);
        $desktop = $this->subscribe($user, 'desktop');
        $this->assertDatabaseCount('push_subscriptions', 2);
        $this->assertStringNotContainsString('googleapis', $phone->getRawOriginal('subscription'));
        $this->assertSame($this->subscription(), $phone->subscription);

        $this->withCookie(PushSubscription::COOKIE, $phone->id)->withCredentials();
        $this->postJson(route('push.test'))->assertAccepted();
        Queue::assertPushedOn('webpush', SendWebPush::class, fn ($job) => $job->deviceId === $phone->id && ! $job->notificationId);
        $this->deleteJson(route('push.destroy'))->assertOk()->assertCookieExpired(PushSubscription::COOKIE);
        $this->assertModelMissing($phone);
        $this->assertModelExists($desktop);
        $this->postJson(route('push.test'))->assertNotFound();

        $this->withCookie(PushSubscription::COOKIE, $desktop->id)->post('/logout')->assertRedirect();
        $this->assertModelMissing($desktop);
    }

    public function test_permissions_endpoints_and_ownership_are_checked(): void
    {
        $this->postJson(route('push.store'), $this->subscription())->assertUnauthorized();
        $this->actingAs($this->user('customer'))->postJson(route('push.store'), $this->subscription())->assertForbidden();
        $phone = $this->subscribe($this->user(), 'phone');
        $this->actingAs($this->user())->postJson(route('push.store'), $this->subscription())->assertConflict();
        $this->withCookie(PushSubscription::COOKIE, $phone->id)->withCredentials()
            ->deleteJson(route('push.destroy'))->assertOk();
        $this->assertModelExists($phone);

        foreach (['https://example.org/abc', 'http://fcm.googleapis.com/wp/abc', 'https://fcm.googleapis.com.example.org/a'] as $url) {
            $this->postJson(route('push.store'), ['endpoint' => $url] + $this->subscription())
                ->assertUnprocessable()->assertJsonValidationErrors('endpoint');
        }

        $this->postJson(route('push.store'), ['keys' => []] + $this->subscription())->assertUnprocessable();
        config(['webpush.private_key' => null]);
        $this->postJson(route('push.store'), $this->subscription())->assertStatus(503);
        $this->get('/account')->assertOk()->assertDontSee('data-key="public-key"', false);
    }

    public function test_signing_in_as_another_user_disconnects_the_previous_browser_only(): void
    {
        $vendor = $this->user();
        $phone = $this->subscribe($vendor, 'phone');
        $desktop = $this->subscribe($vendor, 'desktop');
        $other = $this->user('customer');
        auth()->forgetGuards();
        $this->withCookie(PushSubscription::COOKIE, $desktop->id)
            ->post('/login', ['email' => $other->email, 'password' => 'password'])
            ->assertRedirect()->assertCookieExpired(PushSubscription::COOKIE);
        $this->assertAuthenticatedAs($other);
        $this->assertModelMissing($desktop);
        $this->assertModelExists($phone);
    }

    public function test_orders_queue_push_only_for_current_recipients_and_skip_obsolete_waiting_alerts(): void
    {
        $vendor = $this->user();
        $manager = $this->user('delivery_manager');
        $driver = $this->user('delivery');
        $zone = DeliveryZone::create(['name' => 'غزة', 'slug' => 'gaza']);
        $company = DeliveryCompany::create([
            'name' => 'توصيل', 'manager_id' => $manager->id, 'zone_id' => $zone->id, 'is_active' => true,
        ]);
        DeliveryProfile::create([
            'user_id' => $driver->id, 'company_id' => $company->id, 'zone_id' => $zone->id,
            'type' => DeliveryProfile::TYPE_DRIVER, 'is_active' => true,
        ]);
        $this->subscribe($vendor, 'vendor');
        $this->subscribe($vendor, 'second');
        $this->subscribe($manager->refresh(), 'company');
        $phone = $this->subscribe($driver->refresh(), 'delivery');
        $this->get('/delivery')->assertOk()->assertSee('إشعارات الطلبات على هذا الجهاز');
        $this->subscribe($this->user('delivery'), 'bystander');
        $order = Order::create([
            'vendor_id' => $vendor->id, 'user_id' => $this->user('customer')->id,
            'delivery_zone_id' => $zone->id, 'status' => Order::STATUS_PREPARING,
            'customer_name' => 'معلومات خاصة', 'customer_phone' => '0599000000', 'shipping_address' => 'عنوان خاص',
            'subtotal' => 20, 'delivery_fee' => 5, 'total' => 25, 'payment_method' => 'jawwal_pay', 'payment_status' => 'paid',
        ]);
        $order->vendor->notify(new NewOrderNotification($order));
        app(DeliveryAssignment::class)->dispatch($order);
        Queue::assertPushed(SendWebPush::class, 4);

        $sent = [];
        $sender = $this->mock(WebPushSender::class);
        $sender->shouldReceive('send')->andReturnUsing(function ($sub, $message) use (&$sent) {
            $sent[basename($sub['endpoint'])][] = $message;

            return 201;
        });

        $waiting = Queue::pushed(SendWebPush::class)->firstWhere('deviceId', $phone->id);
        Queue::pushed(SendWebPush::class)->take(2)->each(fn ($job) => $job->handle($sender));
        $this->assertSame('/vendor/orders/'.$order->id.'/edit', $sent['vendor'][0]['url']);
        $this->assertSame($sent['vendor'], $sent['second']);
        $waiting->handle($sender);
        $this->assertStringContainsString('انتظر', $sent['delivery'][0]['body']);
        $order->update(['status' => Order::STATUS_READY]);
        Queue::assertPushed(SendWebPush::class, 6);
        $waiting->handle($sender);
        $this->assertCount(1, $sent['delivery']);
        Queue::pushed(SendWebPush::class)->slice(4)->each(fn ($job) => $job->handle($sender));
        $this->assertStringContainsString('توجّه', $sent['delivery'][1]['body']);
        $this->assertSame($sent['delivery'][0]['tag'], $sent['delivery'][1]['tag']);
        $this->assertSame('/delivery/orders/'.$order->id.'/edit', $sent['delivery'][1]['url']);
        $this->assertSame('/company/orders/'.$order->id.'/edit', $sent['company'][0]['url']);
        $this->assertArrayNotHasKey('bystander', $sent);
        $this->assertStringNotContainsString('معلومات خاصة', json_encode($sent, JSON_UNESCAPED_UNICODE));
    }

    public function test_expired_endpoints_are_removed_and_old_jobs_do_not_send(): void
    {
        $user = $this->user();
        $phone = $this->subscribe($user, 'phone');
        $sender = $this->mock(WebPushSender::class);
        $sender->shouldReceive('send')->once()->andReturn(410);
        $expired = new SendWebPush($phone->id);
        $this->travel(6)->minutes();
        $expired->handle($sender);
        $this->assertModelExists($phone);
        (new SendWebPush($phone->id))->handle($sender);
        $this->assertModelMissing($phone);
        (new SendWebPush($phone->id))->handle($sender);
    }
}
