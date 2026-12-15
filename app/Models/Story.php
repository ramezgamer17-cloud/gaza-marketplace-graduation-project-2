<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Story extends Model
{
    use HasFactory, MassPrunable;

    public const TYPE_IMAGE = 'image';

    public const TYPE_VIDEO = 'video';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_READY = 'ready';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'vendor_id',
        'image',
        'media_path',
        'processed_path',
        'media_type',
        'processing_status',
        'storage_disk',
        'duration_seconds',
        'file_size_bytes',
        'caption',
        'link_url',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'duration_seconds' => 'integer',
            'file_size_bytes' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Story $story): void {
            if (! $story->expires_at) {
                $story->expires_at = now()->addHours((int) config('media.story.ttl_hours', 24));
            }

            if (! $story->media_path && $story->image) {
                $story->media_path = $story->image;
            }

            if (! $story->media_type) {
                $story->media_type = self::TYPE_IMAGE;
            }

            if (! $story->processing_status) {
                $story->processing_status = self::STATUS_READY;
            }

            if (! $story->storage_disk) {
                $story->storage_disk = config('media.disk', 'public');
            }
        });
    }

    public function prunable(): Builder
    {
        return static::where('expires_at', '<=', now());
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }

    public function views(): HasMany
    {
        return $this->hasMany(StoryView::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->where('processing_status', self::STATUS_READY)
            ->where('expires_at', '>', now());
    }

    public function resolvedMediaPath(): ?string
    {
        return $this->processed_path ?: ($this->media_path ?: $this->image);
    }

    public function mediaUrl(): ?string
    {
        $path = $this->resolvedMediaPath();
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return Storage::disk($this->storage_disk ?: config('media.disk', 'public'))->url($path);
    }

    public function isVideo(): bool
    {
        return $this->media_type === self::TYPE_VIDEO;
    }

    public function isViewedBy(?User $user, ?string $sessionId = null): bool
    {
        if ($user) {
            if ($this->relationLoaded('views')) {
                return $this->views->contains('user_id', $user->id);
            }

            return $this->views()->where('user_id', $user->id)->exists();
        }

        if ($sessionId) {
            if ($this->relationLoaded('views')) {
                return $this->views->contains('session_id', $sessionId);
            }

            return $this->views()->where('session_id', $sessionId)->exists();
        }

        return false;
    }

    public function getIsExpiredAttribute(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
