<?php

namespace App\Services;

use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ChatService
{
    /**
     * فتح أو إرجاع المحادثة المباشرة الموحدة بين مستخدمين (بمعرف المستخدم الفريد)
     * لمنع تكرار المحادثات عند تعدد الأدوار (متجر / مستخدم / إدارة).
     */
    public function openDirect(User $userA, User $userB, string $preferredChannel = Conversation::CHANNEL_USER_USER): Conversation
    {
        if ((int) $userA->id === (int) $userB->id) {
            throw new AuthorizationException('لا يمكنك مراسلة نفسك.');
        }

        $existing = Conversation::query()
            ->where('channel_type', '!=', Conversation::CHANNEL_USER_COURIER)
            ->where(function ($q) use ($userA, $userB) {
                $q->where(function ($sub) use ($userA, $userB) {
                    $sub->where('participant_one_id', $userA->id)
                        ->where('participant_two_id', $userB->id);
                })->orWhere(function ($sub) use ($userA, $userB) {
                    $sub->where('participant_one_id', $userB->id)
                        ->where('participant_two_id', $userA->id);
                });
            })
            ->orderByDesc('last_message_at')
            ->first();

        if ($existing) {
            return $existing;
        }

        [$one, $two] = $userA->id < $userB->id ? [$userA->id, $userB->id] : [$userB->id, $userA->id];

        return Conversation::create([
            'channel_type' => $preferredChannel,
            'participant_one_id' => $one,
            'participant_two_id' => $two,
            'customer_id' => $preferredChannel === Conversation::CHANNEL_USER_VENDOR ? $userA->id : null,
            'vendor_id' => $preferredChannel === Conversation::CHANNEL_USER_VENDOR ? $userB->id : null,
            'last_message_at' => now(),
        ]);
    }

    public function openUserVendor(User $customer, User $vendor): Conversation
    {
        return $this->openDirect($customer, $vendor, Conversation::CHANNEL_USER_VENDOR);
    }

    public function openUserUser(User $userA, User $userB): Conversation
    {
        $channel = ($userA->hasRole('admin') || $userB->hasRole('admin'))
            ? Conversation::CHANNEL_ADMIN_SUPPORT
            : Conversation::CHANNEL_USER_USER;

        return $this->openDirect($userA, $userB, $channel);
    }

    public function openUserCourier(Order $order, User $actor): Conversation
    {
        if ($order->status !== Order::STATUS_OUT_FOR_DELIVERY) {
            throw new AuthorizationException('محادثة المندوب متاحة فقط أثناء خروج الطلب للتوصيل.');
        }

        if (! $order->delivery_user_id) {
            throw new AuthorizationException('لم يتم إسناد مندوب لهذا الطلب بعد.');
        }

        $isAllowed = (int) $actor->id === (int) $order->user_id
            || (int) $actor->id === (int) $order->delivery_user_id;

        if (! $isAllowed) {
            throw new AuthorizationException('غير مصرح لك بفتح هذه المحادثة.');
        }

        return Conversation::firstOrCreate(
            [
                'channel_type' => Conversation::CHANNEL_USER_COURIER,
                'order_id' => $order->id,
            ],
            [
                'participant_one_id' => $order->user_id,
                'participant_two_id' => $order->delivery_user_id,
                'customer_id' => $order->user_id,
                'is_archived' => false,
                'last_message_at' => now(),
            ]
        );
    }

    public function openAdminSupport(User $user, ?User $admin = null): Conversation
    {
        $admin ??= User::role('admin')->orderBy('id')->first();

        if (! $admin) {
            throw new AuthorizationException('لا يوجد حساب إدارة متاح حالياً.');
        }

        return $this->openDirect($user, $admin, Conversation::CHANNEL_ADMIN_SUPPORT);
    }

    public function sendMessage(Conversation $conversation, User $sender, ?string $body = null, ?string $attachmentPath = null): Message
    {
        Gate::forUser($sender)->authorize('sendMessage', $conversation);

        $body = $body !== null ? trim($body) : null;
        if ($body === '') {
            $body = null;
        }

        return DB::transaction(function () use ($conversation, $sender, $body, $attachmentPath) {
            $message = Message::create([
                'conversation_id' => $conversation->id,
                'sender_id' => $sender->id,
                'body' => $body,
                'attachment_path' => $attachmentPath,
                'attachment_disk' => $attachmentPath ? 'local' : null,
            ]);

            $conversation->update([
                'last_message_at' => $message->created_at ?? now(),
            ]);

            MessageSent::dispatch($message);

            return $message;
        });
    }

    public function markAsRead(Conversation $conversation, User $reader): void
    {
        $conversation->messages()
            ->where('sender_id', '!=', $reader->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
