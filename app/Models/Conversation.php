<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    use HasFactory;

    public const CHANNEL_USER_VENDOR = 'user_vendor';

    public const CHANNEL_USER_USER = 'user_user';

    public const CHANNEL_USER_COURIER = 'user_courier';

    public const CHANNEL_ADMIN_SUPPORT = 'admin_support';

    protected $fillable = [
        'channel_type',
        'participant_one_id',
        'participant_two_id',
        'order_id',
        'customer_id',
        'vendor_id',
        'last_message_at',
        'is_archived',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'is_archived' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    public function participantOne(): BelongsTo
    {
        return $this->belongsTo(User::class, 'participant_one_id');
    }

    public function participantTwo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'participant_two_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function scopeForUser(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user) {
            $q->where('participant_one_id', $user->id)
                ->orWhere('participant_two_id', $user->id)
                ->orWhere('customer_id', $user->id)
                ->orWhere('vendor_id', $user->id);

            if ($user->hasRole('admin')) {
                $q->orWhere('channel_type', self::CHANNEL_ADMIN_SUPPORT);
            }
        });
    }

    public function hasParticipant(User $user): bool
    {
        return (int) $this->participant_one_id === (int) $user->id
            || (int) $this->participant_two_id === (int) $user->id
            || (int) $this->customer_id === (int) $user->id
            || (int) $this->vendor_id === (int) $user->id
            || ($this->channel_type === self::CHANNEL_ADMIN_SUPPORT && $user->hasRole('admin'));
    }

    public function otherParticipant(User $user): ?User
    {
        $p1 = $this->participantOne ?? $this->customer;
        $p2 = $this->participantTwo ?? $this->vendor;

        if ($p1 && (int) $p1->id === (int) $user->id) {
            return $p2;
        }

        return $p1;
    }

    public function unreadCountFor(User $user): int
    {
        return $this->messages()
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->count();
    }

    public function isCourierChannelActive(): bool
    {
        if ($this->channel_type !== self::CHANNEL_USER_COURIER) {
            return true;
        }

        if ($this->is_archived) {
            return false;
        }

        return $this->order?->status === Order::STATUS_OUT_FOR_DELIVERY;
    }

    public function canSendMessage(User $user): bool
    {
        if (! $this->hasParticipant($user) || $this->is_archived) {
            return false;
        }

        if ($this->channel_type === self::CHANNEL_USER_COURIER) {
            return $this->order?->status === Order::STATUS_OUT_FOR_DELIVERY;
        }

        return true;
    }

    public static function channelLabels(): array
    {
        return [
            self::CHANNEL_USER_VENDOR => 'متجر',
            self::CHANNEL_USER_USER => 'محادثة',
            self::CHANNEL_USER_COURIER => 'توصيل',
            self::CHANNEL_ADMIN_SUPPORT => 'دعم الإدارة',
        ];
    }
}
