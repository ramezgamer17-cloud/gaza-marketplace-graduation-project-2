<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class RoleUpgradeRequest extends Model
{
    use HasFactory;

    public const ROLE_VENDOR = 'vendor';

    public const ROLE_DELIVERY = 'delivery';

    public const ROLE_DELIVERY_MANAGER = 'delivery_manager';

    public const STATUS_PENDING = 'pending';

    public const STATUS_UNDER_REVIEW = 'under_review';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'user_id',
        'requested_role',
        'status',
        'payload',
        'identity_document',
        'identity_document_disk',
        'admin_notes',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class, 'role_upgrade_request_id');
    }

    public static function roleLabels(): array
    {
        return [
            self::ROLE_VENDOR => 'بائع / فتح متجر',
            self::ROLE_DELIVERY => 'مندوب توصيل',
            self::ROLE_DELIVERY_MANAGER => 'مدير شركة توصيل',
        ];
    }

    public static function statusLabels(): array
    {
        return [
            self::STATUS_PENDING => 'بانتظار المراجعة',
            self::STATUS_UNDER_REVIEW => 'قيد التدقيق',
            self::STATUS_APPROVED => 'تمت الموافقة',
            self::STATUS_REJECTED => 'مرفوض',
        ];
    }
}
