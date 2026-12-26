<?php

namespace App\Livewire;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use App\Models\User;
use App\Services\ChatService;
use App\Services\MediaOptimizationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

class ChatWidget extends Component
{
    use EditsMessages;
    use WithFileUploads;

    #[Locked]
    public array $history = [];

    #[Locked]
    public ?int $firstMessage = null;

    public function loadOlder(): void
    {
        $thread = $this->currentThread();
        abort_unless($thread->hasParticipant(auth()->user()), 403);
        if (! $this->firstMessage) {
            return;
        }
        $end = $this->history[0]['from'] ?? $this->firstMessage;
        $ids = $thread->messages()->where('id', '<', $end)->latest('id')->limit(30)->pluck('id');
        if ($ids->isNotEmpty()) {
            array_unshift($this->history, ['from' => $ids->last(), 'until' => $end]);
        }
    }

    public bool $embedded = false;

    public bool $isOpen = false;

    #[Locked]
    public ?int $activeConversationId = null;

    public string $messageBody = '';

    #[Locked]
    public ?int $editingMessageId = null;

    public string $editedBody = '';

    public $attachment = null;

    public string $userSearch = '';

    public string $channelFilter = 'all';

    public ?string $errorNotice = null;

    public function mount(bool $embedded = false, ?int $conversationId = null): void
    {
        $this->embedded = $embedded;
        if ($embedded) {
            $this->isOpen = true;
        }

        if ($conversationId) {
            $this->isOpen = true;
            $this->selectConversation($conversationId);
        }
    }

    #[On('open-chat-widget')]
    public function openWidget(): void
    {
        $this->isOpen = true;
        $this->errorNotice = null;
    }

    #[On('open-vendor-chat')]
    public function openVendorChat(int $vendorId): void
    {
        $user = auth()->user();
        $vendor = User::find($vendorId);
        if (! $user || ! $vendor) {
            return;
        }

        try {
            $conversation = app(ChatService::class)->openUserVendor($user, $vendor);
            $this->isOpen = true;
            $this->selectConversation($conversation->id);
        } catch (AuthorizationException $e) {
            $this->isOpen = true;
            $this->errorNotice = $e->getMessage();
        }
    }

    #[On('open-courier-chat')]
    public function openCourierChat(int $orderId): void
    {
        $user = auth()->user();
        $order = Order::find($orderId);
        if (! $user || ! $order) {
            return;
        }

        try {
            $conversation = app(ChatService::class)->openUserCourier($order, $user);
            $this->isOpen = true;
            $this->selectConversation($conversation->id);
        } catch (AuthorizationException $e) {
            $this->isOpen = true;
            $this->errorNotice = $e->getMessage();
        }
    }

    #[On('open-user-chat')]
    public function openUserChat(int $userId): void
    {
        $user = auth()->user();
        $target = User::find($userId);
        if (! $user || ! $target) {
            return;
        }

        try {
            $conversation = app(ChatService::class)->openUserUser($user, $target);
            $this->isOpen = true;
            $this->selectConversation($conversation->id);
        } catch (AuthorizationException $e) {
            $this->isOpen = true;
            $this->errorNotice = $e->getMessage();
        }
    }

    #[On('open-support-chat')]
    public function openSupportChat(): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        try {
            $conversation = app(ChatService::class)->openAdminSupport($user);
            $this->isOpen = true;
            $this->selectConversation($conversation->id);
        } catch (AuthorizationException $e) {
            $this->isOpen = true;
            $this->errorNotice = $e->getMessage();
        }
    }

    public function closeWidget(): void
    {
        if (! $this->embedded) {
            $this->cancelEdit();
            $this->isOpen = false;
        }
    }

    public function backToConversations(): void
    {
        $this->cancelEdit();
        $this->activeConversationId = null;
    }

    public function selectConversation(int $conversationId): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        $conversation = Conversation::find($conversationId);
        if (! $conversation || ! $conversation->hasParticipant($user)) {
            return;
        }

        $this->cancelEdit();
        $this->history = [];
        $this->firstMessage = null;
        $this->activeConversationId = $conversation->id;
        $this->errorNotice = null;
        app(ChatService::class)->markAsRead($conversation, $user);
    }

    public function sendMessage(): void
    {
        $user = auth()->user();
        if (! $user || ! $this->activeConversationId) {
            return;
        }

        $this->validate([
            'messageBody' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'image', 'max:1024'], // أقل من 1 ميجابايت
        ], [
            'attachment.image' => 'يرجى اختيار ملف صورة صالح.',
            'attachment.max' => 'حجم الصورة يجب أن يكون أقل من 1 ميجابايت.',
        ]);

        if (trim($this->messageBody) === '' && ! $this->attachment) {
            $this->errorNotice = 'اكتب رسالة أو أرفق صورة قبل الإرسال.';

            return;
        }

        $conversation = Conversation::with('order')->find($this->activeConversationId);
        if (! $conversation) {
            return;
        }

        try {
            Gate::forUser($user)->authorize('sendMessage', $conversation);
            $attachmentPath = null;
            if ($this->attachment) {
                $attachmentPath = app(MediaOptimizationService::class)->storeOptimizedImage(
                    $this->attachment,
                    'chat-attachments',
                    'default',
                    'local'
                );
            }

            app(ChatService::class)->sendMessage($conversation, $user, $this->messageBody, $attachmentPath);
            $this->messageBody = '';
            $this->attachment = null;
            $this->errorNotice = null;
            $this->dispatch('chat-message-sent');
        } catch (AuthorizationException $e) {
            $this->errorNotice = $e->getMessage();
        }
    }

    public function startUserChat(int $targetUserId): void
    {
        $this->userSearch = '';
        $this->openUserChat($targetUserId);
    }

    public function getConversationsProperty(): Collection
    {
        $user = auth()->user();
        if (! $user) {
            return collect();
        }

        $query = Conversation::query()
            ->forUser($user)
            ->with([
                'participantOne.vendorProfile',
                'participantOne.deliveryProfile',
                'participantOne.roles',
                'participantTwo.vendorProfile',
                'participantTwo.deliveryProfile',
                'participantTwo.roles',
                'customer',
                'vendor',
                'order',
            ])
            ->withCount(['messages as unread_count' => fn ($q) => $q->where('sender_id', '!=', $user->id)->whereNull('read_at')])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');

        if ($this->channelFilter !== 'all') {
            $query->where('channel_type', $this->channelFilter);
        }

        return $query->limit(40)->get();
    }

    public function getTotalUnreadProperty(): int
    {
        $user = auth()->user();
        if (! $user) {
            return 0;
        }

        return Message::whereNull('read_at')->where('sender_id', '!=', $user->id)
            ->whereHas('conversation', fn ($q) => $q->forUser($user))->count();
    }

    public function getActiveConversationProperty(): ?Conversation
    {
        if (! $this->activeConversationId || ! auth()->check()) {
            return null;
        }

        $conversation = Conversation::with([
            'participantOne.vendorProfile',
            'participantOne.deliveryProfile',
            'participantOne.roles',
            'participantTwo.vendorProfile',
            'participantTwo.deliveryProfile',
            'participantTwo.roles',
            'order.customer',
        ])->find($this->activeConversationId);

        if ($conversation && $conversation->hasParticipant(auth()->user())) {
            app(ChatService::class)->markAsRead($conversation, auth()->user());
            $rows = $conversation->messages()->latest('id')->limit(30)->get()->reverse()->values();
            $first = $rows->first()?->id;
            if ($first && $this->history && $this->firstMessage && $first !== $this->firstMessage) {
                if ($first > $this->firstMessage) {
                    $this->history[] = ['from' => $this->firstMessage, 'until' => $first];
                } else {
                    while ($this->history && end($this->history)['from'] >= $first) {
                        array_pop($this->history);
                    }
                    if ($this->history) {
                        $this->history[array_key_last($this->history)]['until'] = $first;
                    }
                }
            }
            $this->firstMessage = $first;
            $conversation->setRelation('messages', $rows);
            $before = $this->history[0]['from'] ?? $first;
            $conversation->hasEarlier = $before && $conversation->messages()->where('id', '<', $before)->exists();

            return $conversation;
        }

        return null;
    }

    public function getSearchedUsersProperty(): Collection
    {
        $term = trim($this->userSearch);
        if (mb_strlen($term) < 2 || ! auth()->check()) {
            return collect();
        }

        return User::query()
            ->where('id', '!=', auth()->id())
            ->where('is_active', true)
            ->with(['vendorProfile', 'deliveryProfile', 'roles'])
            ->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhereHas('vendorProfile', fn ($v) => $v->where('store_name', 'like', "%{$term}%"));
            })
            ->limit(8)
            ->get();
    }

    public function render()
    {
        return view('livewire.chat-widget');
    }
}
