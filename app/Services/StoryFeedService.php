<?php

namespace App\Services;

use App\Models\StoreFavorite;
use App\Models\StoreRating;
use App\Models\Story;
use App\Models\User;
use Illuminate\Support\Collection;

class StoryFeedService
{
    /**
     * بناء شريط القصص مرتباً حسب:
     * 1) المتاجر المفضلة للمستخدم أولاً
     * 2) أعلى المتاجر تقييماً كخيار احتياطي، ثم الأحدث.
     */
    public function feedFor(?User $user, ?string $sessionId = null): Collection
    {
        $stories = Story::query()
            ->active()
            ->with(['vendor.vendorProfile', 'views'])
            ->whereHas('vendor.vendorProfile', fn ($q) => $q->where('is_active', true))
            ->latest('created_at')
            ->get();

        if ($stories->isEmpty()) {
            return collect();
        }

        $favoritedVendorIds = [];
        if ($user) {
            $favoritedVendorIds = StoreFavorite::query()
                ->where('store_favorites.user_id', $user->id)
                ->join('vendor_profiles', 'vendor_profiles.id', '=', 'store_favorites.vendor_profile_id')
                ->pluck('vendor_profiles.user_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $storeProfileIds = $stories->pluck('vendor.vendorProfile.id')->filter()->unique()->values();
        $ratingsByProfile = StoreRating::query()
            ->whereIn('vendor_profile_id', $storeProfileIds)
            ->selectRaw('vendor_profile_id, AVG(rating) as avg_rating')
            ->groupBy('vendor_profile_id')
            ->pluck('avg_rating', 'vendor_profile_id');

        return $stories
            ->groupBy('vendor_id')
            ->map(function (Collection $vendorStories, int|string $vendorId) use ($favoritedVendorIds, $ratingsByProfile, $user, $sessionId) {
                $vendor = $vendorStories->first()->vendor;
                $profile = $vendor?->vendorProfile;
                $isFavorite = in_array((int) $vendorId, $favoritedVendorIds, true);
                $avgRating = $profile ? (float) ($ratingsByProfile[$profile->id] ?? 0) : 0.0;
                $hasUnviewed = $vendorStories->contains(fn (Story $s) => ! $s->isViewedBy($user, $sessionId));

                return [
                    'vendor_id' => (int) $vendorId,
                    'vendor_profile_id' => $profile?->id,
                    'store_name' => $profile?->store_name ?? $vendor?->name ?? 'متجر',
                    'store_url' => $profile ? route('stores.show', $profile) : '#',
                    'logo_url' => $profile?->logo ? \Storage::disk('public')->url($profile->logo) : null,
                    'is_favorite' => $isFavorite,
                    'rating' => round($avgRating, 2),
                    'has_unviewed' => $hasUnviewed,
                    'latest_at' => $vendorStories->max('created_at')?->timestamp ?? 0,
                    'stories' => $vendorStories->sortBy('created_at')->values()->map(fn (Story $s) => [
                        'id' => $s->id,
                        'media_url' => $s->mediaUrl(),
                        'media_type' => $s->media_type,
                        'caption' => $s->caption,
                        'link_url' => $s->link_url,
                        'viewed' => $s->isViewedBy($user, $sessionId),
                        'created_human' => $s->created_at?->diffForHumans(),
                        'view_url' => route('stories.view', $s),
                    ])->all(),
                ];
            })
            ->sortByDesc(function (array $group) {
                return [
                    $group['is_favorite'] ? 1 : 0,
                    $group['has_unviewed'] ? 1 : 0,
                    $group['rating'],
                    $group['latest_at'],
                ];
            })
            ->values();
    }
}
