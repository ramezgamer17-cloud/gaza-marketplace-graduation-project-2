<?php

namespace App\Livewire;

use Livewire\Attributes\Locked;
use Livewire\Component;

class ChatHistory extends Component
{
    use EditsMessages;

    #[Locked]
    public int $activeConversationId;

    #[Locked]
    public int $from;

    #[Locked]
    public int $until;

    #[Locked]
    public ?int $editingMessageId = null;

    public string $editedBody = '';

    public function render()
    {
        $conv = $this->currentThread();
        abort_unless($conv->hasParticipant(auth()->user()), 403);

        return view('livewire.chat-history', [
            'conv' => $conv, 'canSend' => $conv->canSendMessage(auth()->user()),
            'rows' => $conv->messages()->where('id', '>=', $this->from)->where('id', '<', $this->until)->orderBy('id')->limit(30)->get(),
        ]);
    }
}
