<?php

namespace App\Livewire;

use App\Models\Conversation;
use App\Services\ChatService;

trait EditsMessages
{
    private function currentThread(): Conversation
    {
        abort_unless(auth()->check() && $this->activeConversationId, 403);

        return Conversation::findOrFail($this->activeConversationId);
    }

    public function startEdit(int $messageId, ChatService $chat): void
    {
        $message = $chat->ownMessage($this->currentThread(), auth()->user(), $messageId);
        $this->resetValidation('editedBody');
        $this->editingMessageId = $message->id;
        $this->editedBody = $message->body ?? '';
    }

    public function cancelEdit(): void
    {
        $this->reset('editingMessageId', 'editedBody');
        $this->resetValidation('editedBody');
    }

    public function saveEdit(ChatService $chat): void
    {
        if ($this->editingMessageId === null) {
            return;
        }

        $chat->editMessage($this->currentThread(), auth()->user(), $this->editingMessageId, $this->editedBody);
        $this->cancelEdit();
    }

    public function deleteMessage(int $messageId, bool $imageOnly = false): void
    {
        app(ChatService::class)->deleteMessage($this->currentThread(), auth()->user(), $messageId, $imageOnly);
        if ($this->editingMessageId === $messageId) {
            $this->cancelEdit();
        }
    }
}
