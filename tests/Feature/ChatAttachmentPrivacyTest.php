<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ChatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatAttachmentPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_conversation_participants_can_view_an_attachment(): void
    {
        Storage::fake('local');
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $outsider = User::factory()->create();
        $chat = app(ChatService::class);
        $conversation = $chat->openUserUser($sender, $recipient);
        $path = 'chat-attachments/example.webp';
        Storage::disk('local')->put($path, 'image bytes');
        $message = $chat->sendMessage($conversation, $sender, null, $path);

        $this->get($message->attachmentUrl())->assertRedirect(route('login'));
        $this->actingAs($outsider)->get($message->attachmentUrl())->assertForbidden();
        $this->actingAs($recipient)->get($message->attachmentUrl())->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_legacy_attachments_move_after_verification(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $chat = app(ChatService::class);
        $conversation = $chat->openUserUser($sender, $recipient);
        $path = 'chat-attachments/legacy.webp';
        Storage::disk('public')->put($path, 'legacy bytes');
        $message = $chat->sendMessage($conversation, $sender, 'مرحبا');
        $message->update(['attachment_path' => $path, 'attachment_disk' => 'public']);

        $this->artisan('media:secure-chat-attachments')->assertSuccessful();
        Storage::disk('public')->assertExists($path);
        $this->artisan('media:secure-chat-attachments', ['--apply' => true])->assertSuccessful();
        $this->assertSame('local', $message->refresh()->attachment_disk);
        $this->assertSame('legacy bytes', Storage::disk('local')->get($path));
        Storage::disk('public')->assertMissing($path);
    }
}
