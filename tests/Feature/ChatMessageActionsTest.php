<?php

namespace Tests\Feature;

use App\Livewire\ChatWidget;
use App\Models\User;
use App\Services\ChatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ChatMessageActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_editing_preserves_draft_read_status_and_time_and_can_be_cancelled(): void
    {
        [$sender, $peer] = User::factory()->count(2)->create();
        $chat = app(ChatService::class);
        $thread = $chat->openUserUser($sender, $peer);
        $message = $chat->sendMessage($thread, $sender, 'قبل');
        $chat->markAsRead($thread, $peer);
        $seen = $message->refresh()->read_at;
        $this->travel(2)->minutes();
        $component = Livewire::actingAs($sender)->test(ChatWidget::class, ['conversationId' => $thread->id])
            ->assertDontSee('تم التعديل')->assertSee('خيارات الرسالة')
            ->set('messageBody', 'مسودة')->call('startEdit', $message->id)
            ->assertSet('editedBody', 'قبل')->set('editedBody', '   ')->call('saveEdit')
            ->assertHasErrors('editedBody')->set('editedBody', str_repeat('a', 2001))->call('saveEdit')
            ->assertHasErrors('editedBody')->set('editedBody', ' بعد ')->call('saveEdit')
            ->assertHasNoErrors()->assertSee('تم التعديل')->assertSet('messageBody', 'مسودة')
            ->assertSet('editingMessageId', null);
        $this->assertSame('بعد', $message->refresh()->body);
        $this->assertTrue($message->read_at->equalTo($seen));
        $this->assertTrue($thread->fresh()->last_message_at->equalTo($message->created_at));
        $component->call('startEdit', $message->id)->set('editedBody', 'تغيير')
            ->call('cancelEdit')->assertSet('editedBody', '');
        $this->assertSame('بعد', $message->refresh()->body);
        Livewire::actingAs($peer)->test(ChatWidget::class, ['conversationId' => $thread->id])
            ->assertSee('بعد')->assertDontSee('خيارات الرسالة');
    }

    public function test_sender_can_remove_just_the_image_and_the_old_url_stops_working(): void
    {
        $disk = Storage::fake('local');
        [$sender, $peer] = User::factory()->count(2)->create();
        $chat = app(ChatService::class);
        $thread = $chat->openUserUser($sender, $peer);
        $disk->put($path = 'chat-attachments/test.webp', 'image');
        $message = $chat->sendMessage($thread, $sender, 'تفاصيل', $path);
        $url = $message->attachmentUrl();
        Livewire::actingAs($sender)->test(ChatWidget::class, ['conversationId' => $thread->id, 'embedded' => true])
            ->assertSee('حذف الصورة فقط')->call('deleteMessage', $message->id, true)
            ->assertSee('تفاصيل')->assertDontSee('تكبير صورة المرفق');
        $disk->assertMissing($path);
        $this->assertNull($message->refresh()->attachment_path);
        $this->assertSame('تفاصيل', $message->body);
        $this->actingAs($peer)->get($url)->assertNotFound();
    }

    public function test_whole_message_deletion_updates_thread_and_only_removes_unshared_files(): void
    {
        $disk = Storage::fake('public');
        [$sender, $peer] = User::factory()->count(2)->create();
        $chat = app(ChatService::class);
        $thread = $chat->openUserUser($sender, $peer);
        $disk->put($path = 'chat-attachments/shared.png', 'image');
        $first = $chat->sendMessage($thread, $sender, 'أول رسالة');
        $first->update(['attachment_path' => $path, 'attachment_disk' => 'public']);
        $this->travel(2)->minutes();
        $last = $chat->sendMessage($thread, $sender, null, $path);
        $last->update(['attachment_disk' => null]);
        $widget = Livewire::actingAs($sender)->test(ChatWidget::class, ['conversationId' => $thread->id])
            ->call('deleteMessage', $last->id);
        $disk->assertExists($path);
        $this->assertModelMissing($last);
        $this->assertTrue($thread->fresh()->last_message_at->equalTo($first->created_at));
        $this->assertSame(1, $thread->unreadCountFor($peer));
        $widget->call('deleteMessage', $first->id)->assertSee('ابدأ المحادثة الآن');
        $disk->assertMissing($path);
        $this->assertNull($thread->fresh()->last_message_at);
        $this->assertSame(0, $thread->unreadCountFor($peer));
    }

    public function test_only_the_sender_in_the_active_writable_conversation_can_make_changes(): void
    {
        [$sender, $peer, $other] = User::factory()->count(3)->create();
        $chat = app(ChatService::class);
        $thread = $chat->openUserUser($sender, $peer);
        $different = $chat->openUserUser($sender, $other);
        $message = $chat->sendMessage($thread, $sender, 'محفوظة');
        foreach ([[$peer, $thread], [$sender, $different]] as [$actor, $conversation]) {
            foreach (['startEdit', 'deleteMessage'] as $action) {
                Livewire::actingAs($actor)->test(ChatWidget::class, ['conversationId' => $conversation->id])
                    ->call($action, $message->id)->assertForbidden();
            }
        }
        $widget = Livewire::actingAs($sender)->test(ChatWidget::class, ['conversationId' => $thread->id])
            ->call('startEdit', $message->id)->set('editedBody', 'تعديل');
        $thread->update(['is_archived' => true]);
        $widget->call('saveEdit')->assertForbidden();
        Livewire::actingAs($sender)->test(ChatWidget::class, ['conversationId' => $thread->id])
            ->assertDontSee('خيارات الرسالة')->call('deleteMessage', $message->id)->assertForbidden();
        $this->assertSame('محفوظة', $message->refresh()->body);
    }
}
