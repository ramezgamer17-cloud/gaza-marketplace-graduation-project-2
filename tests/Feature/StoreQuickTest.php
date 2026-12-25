<?php

namespace Tests\Feature;

use App\Livewire\ChatWidget;
use App\Livewire\OrderAlerts;
use App\Models\Conversation;
use App\Models\User;
use App\Models\VendorProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StoreQuickTest extends TestCase
{
    use RefreshDatabase;

    private function shop(): VendorProfile
    {
        $owner = User::factory()->create();
        $owner->assignRole(Role::firstOrCreate(['name' => 'vendor', 'guard_name' => 'web']));

        return VendorProfile::create(['user_id' => $owner->id, 'store_name' => 'سوق', 'store_type' => 'supermarket', 'is_active' => true])->refresh();
    }

    public function test_quick_controls_are_owner_scoped_and_share_panel_data(): void
    {
        Storage::fake('public');
        $store = $this->shop();
        $other = $this->shop();
        $url = route('stores.manage', $store);
        $page = route('stores.show', $store);
        $payload = ['action' => 'section', 'name' => 'قسم أول', 'sort_order' => 4];
        $this->actingAs($other->user)->get($page)->assertOk()->assertDontSee('data-quick=', false);
        $this->post($url, $payload)->assertForbidden();
        $this->actingAs($store->user)->post($url, $payload)->assertRedirect($page);
        $section = $store->user->sections()->sole();
        $this->get($page)->assertOk()->assertSee('إضافة منتج')->assertSee('إضافة ستوري');
        $this->post($url, ['record' => $section->id, 'sort_order' => 2] + $payload)->assertRedirect($page);
        $this->assertSame(2, $section->refresh()->sort_order);
        $item = ['action' => 'product', 'name' => 'خلاط', 'price' => 32, 'stock' => 5, 'section_id' => $section->id];
        $this->actingAs($other->user)->post(route('stores.manage', $other), $item)->assertNotFound();
        $this->actingAs($store->user)->post($url, $item)->assertRedirect($page);
        $this->assertSame('خلاط', $section->products()->sole()->name);
        $this->get($page)->assertOk()->assertSee('تعديل المنتج');
        $this->post($url, ['action' => 'story', 'photo' => UploadedFile::fake()->image('s.jpg')])->assertRedirect($page);
        Storage::disk('public')->assertExists($store->user->stories()->sole()->media_path);
    }

    public function test_favorite_alerts_target_only_followers(): void
    {
        $store = $this->shop();
        $fan = User::factory()->create();
        $buyer = User::factory()->create();
        $store->favorites()->create(['user_id' => $fan->id]);
        $item = $store->user->products()->create(['name' => 'خلاط', 'price' => 30, 'stock' => 5, 'is_active' => true]);
        $buyer->favorites()->create(['product_id' => $item->id]);
        $item->update(['price' => 25]);
        $item->update(['stock' => 3]);
        $this->assertStringContainsString('جديد', $fan->notifications()->sole()->data['title']);
        $this->assertStringContainsString('سعر', $buyer->notifications()->sole()->data['title']);
        Livewire::actingAs($buyer->refresh())->test(OrderAlerts::class)->call('checkOrders')->assertDispatched('order-toasts');
        $this->get('/favorites')->assertOk()->assertSee('السعر الجديد');
    }

    public function test_closed_chat_counts_received_messages_only(): void
    {
        [$me, $other] = User::factory()->count(2)->create();
        $chat = Conversation::create(['participant_one_id' => $me->id, 'participant_two_id' => $other->id, 'channel_type' => 'user_user']);
        $chat->messages()->create(['sender_id' => $me->id, 'body' => 'a']);
        $received = $chat->messages()->create(['sender_id' => $other->id, 'body' => 'b']);
        $component = Livewire::actingAs($me)->test(ChatWidget::class)->assertSeeHtml('data-chat-unread="1"');
        $received->update(['read_at' => now()]);
        $component->call('$refresh')->assertSeeHtml('data-chat-unread="0"');
    }
}
