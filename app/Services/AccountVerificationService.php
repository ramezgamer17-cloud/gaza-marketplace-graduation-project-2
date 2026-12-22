<?php

namespace App\Services;

use App\Models\RoleUpgradeRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;

class AccountVerificationService
{
    public function __construct(private MediaOptimizationService $media) {}

    public function submit(User $user, string $role, array $payload, ?UploadedFile $document, bool $needsReview): void
    {
        $pending = RoleUpgradeRequest::query()->where('user_id', $user->id)
            ->where('requested_role', $role)
            ->whereIn('status', [RoleUpgradeRequest::STATUS_PENDING, RoleUpgradeRequest::STATUS_UNDER_REVIEW])
            ->latest()->first();

        if (! $needsReview && ! $document && blank($payload['notes'] ?? null) && ! $pending) {
            return;
        }

        $path = null;
        if ($document) {
            $path = str_starts_with((string) $document->getMimeType(), 'image/')
                ? $this->media->storeOptimizedImage($document, 'verification-docs', 'document', 'local')
                : $document->store('verification-docs', 'local');
        }

        $pending ??= new RoleUpgradeRequest(['user_id' => $user->id, 'requested_role' => $role]);
        if ($pending->exists && blank($payload['notes'] ?? null)) {
            $payload['notes'] = $pending->payload['notes'] ?? null;
        }
        $pending->fill(['payload' => $payload, 'status' => RoleUpgradeRequest::STATUS_PENDING]);
        if ($path) {
            $pending->fill(['identity_document' => $path, 'identity_document_disk' => 'local']);
        }
        $pending->save();
    }
}
