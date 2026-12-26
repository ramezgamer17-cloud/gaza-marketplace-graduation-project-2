<?php

namespace Tests\Feature;

use App\Livewire\ChatWidget;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\User;
use App\Services\ChatService;
use App\Services\OrderStateMachine;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ChatSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['customer', 'vendor', 'delivery', 'admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    public function test_courier_chat_only_allowed_while_out_for_delivery_and_auto_archives_on_delivery(): void
    {
        $customer = User::factory()->create(['phone' => '0599112233']);
        $vendor = User::factory()->create();
        $vendor->assignRole('vendor');
        $courier = User::factory()->create();
        $courier->assignRole('delivery');

        $order = Order::create([
            'payment_status' => 'paid',
            'user_id' => $customer->id,
            'vendor_id' => $vendor->id,
            'delivery_user_id' => $courier->id,
            'status' => Order::STATUS_ASSIGNED,
            'subtotal' => 30,
            'delivery_fee' => 5,
            'total' => 35,
            'customer_name' => $customer->name,
            'customer_phone' => '0599112233',
            'shipping_address' => 'غزة',
        ]);

        $chat = app(ChatService::class);

        try {
            $chat->openUserCourier($order, $customer);
            $this->fail('Expected AuthorizationException before out_for_delivery.');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }

        $sm = app(OrderStateMachine::class);
        $sm->transition($order, Order::STATUS_OUT_FOR_DELIVERY, $courier);

        $conversation = $chat->openUserCourier($order->fresh(), $customer);
        $this->assertSame(Conversation::CHANNEL_USER_COURIER, $conversation->channel_type);

        $chat->sendMessage($conversation, $customer, 'أين وصلت؟');

        // Courier sees customer phone in Livewire ChatWidget
        Livewire::actingAs($courier)
            ->test(ChatWidget::class, ['conversationId' => $conversation->id])
            ->assertSee('0599112233');

        // Complete delivery -> conversation auto-archives
        $sm->transition($order->fresh(), Order::STATUS_DELIVERED, $courier);
        $this->assertTrue($conversation->fresh()->is_archived);

        $this->expectException(AuthorizationException::class);
        $chat->sendMessage($conversation->fresh(), $customer, 'رسالة بعد التسليم');
    }

    public function test_user_to_user_and_admin_support_channels_work(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $chat = app(ChatService::class);

        $u2u = $chat->openUserUser($userA, $userB);
        $msg = $chat->sendMessage($u2u, $userA, 'مرحبا');
        $this->assertSame('مرحبا', $msg->body);

        $support = $chat->openAdminSupport($userA, $admin);
        $this->assertSame(Conversation::CHANNEL_ADMIN_SUPPORT, $support->channel_type);
        $chat->sendMessage($support, $userA, 'أحتاج توثيق حسابي');
        $this->assertCount(1, $support->messages);
    }

    public function test_user_can_send_lightweight_screenshot_to_support_and_reject_oversized_images(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $admin = User::factory()->create(['name' => 'هبة أبو غالي']);
        $admin->assignRole('admin');
        $user = User::factory()->create(['name' => 'رامز أبو مصطفى']);

        $support = app(ChatService::class)->openAdminSupport($user, $admin);

        // Oversized (> 1MB / 1024 KB) is rejected
        $tooBig = UploadedFile::fake()->create('huge.png', 1500, 'image/png');
        Livewire::actingAs($user)
            ->test(ChatWidget::class, ['conversationId' => $support->id])
            ->set('attachment', $tooBig)
            ->call('sendMessage')
            ->assertHasErrors(['attachment']);

        // Valid screenshot (< 1MB) is optimized to WebP and attached
        $screenshot = UploadedFile::fake()->image('issue.png', 640, 480);
        Livewire::actingAs($user)
            ->test(ChatWidget::class, ['conversationId' => $support->id])
            ->set('attachment', $screenshot)
            ->set('messageBody', 'لقطة شاشة للمشكلة')
            ->call('sendMessage')
            ->assertHasNoErrors();

        $msg = $support->messages()->latest('id')->first();
        $this->assertNotNull($msg->attachment_path);
        $this->assertStringEndsWith('.webp', $msg->attachment_path);
        Storage::disk('local')->assertExists($msg->attachment_path);
        Storage::disk('public')->assertMissing($msg->attachment_path);
    }

    public function test_direct_conversations_never_duplicate_across_user_roles(): void
    {
        $adminVendor = User::factory()->create(['name' => 'هبة أبو غالي']);
        $adminVendor->assignRole('admin');
        $adminVendor->assignRole('vendor');

        $customer = User::factory()->create(['name' => 'رامز أبو مصطفى']);

        $chat = app(ChatService::class);

        $c1 = $chat->openUserVendor($customer, $adminVendor);
        $c2 = $chat->openUserUser($customer, $adminVendor);
        $c3 = $chat->openAdminSupport($customer, $adminVendor);

        $this->assertSame($c1->id, $c2->id);
        $this->assertSame($c1->id, $c3->id);
        $this->assertSame(1, Conversation::count());
    }
}
