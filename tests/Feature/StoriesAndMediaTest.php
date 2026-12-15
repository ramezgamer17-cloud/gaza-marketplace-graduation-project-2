<?php

namespace Tests\Feature;

use App\Models\DeliveryZone;
use App\Models\StoreFavorite;
use App\Models\StoreRating;
use App\Models\Story;
use App\Models\User;
use App\Models\VendorProfile;
use App\Services\MediaOptimizationService;
use App\Services\StoryFeedService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StoriesAndMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_story_feed_prioritizes_favorites_then_highest_rated_and_tracks_views(): void
    {
        Role::firstOrCreate(['name' => 'vendor', 'guard_name' => 'web']);
        $zone = DeliveryZone::create(['name' => 'غزة', 'delivery_fee' => 5, 'is_active' => true]);

        $favVendor = User::factory()->create();
        $favVendor->assignRole('vendor');
        $favProfile = VendorProfile::create([
            'user_id' => $favVendor->id,
            'store_name' => 'متجر مفضل',
            'store_type' => 'grocery',
            'zone_id' => $zone->id,
            'is_active' => true,
            'is_approved' => true,
        ]);

        $topRatedVendor = User::factory()->create();
        $topRatedVendor->assignRole('vendor');
        $topRatedProfile = VendorProfile::create([
            'user_id' => $topRatedVendor->id,
            'store_name' => 'متجر ممتاز',
            'store_type' => 'grocery',
            'zone_id' => $zone->id,
            'is_active' => true,
            'is_approved' => true,
        ]);

        $customer = User::factory()->create();
        StoreFavorite::create(['user_id' => $customer->id, 'vendor_profile_id' => $favProfile->id]);
        StoreRating::create(['user_id' => $customer->id, 'vendor_profile_id' => $topRatedProfile->id, 'rating' => 5]);

        $favStory = Story::create(['vendor_id' => $favVendor->id, 'image' => 'stories/a.webp', 'caption' => 'عرض']);
        Story::create(['vendor_id' => $topRatedVendor->id, 'image' => 'stories/b.webp', 'caption' => 'جديد']);
        Story::create([
            'vendor_id' => $topRatedVendor->id,
            'image' => 'stories/old.webp',
            'expires_at' => now()->subHour(),
        ]);

        $feed = app(StoryFeedService::class)->feedFor($customer);
        $this->assertCount(2, $feed);
        $this->assertSame($favVendor->id, $feed->first()['vendor_id']);
        $this->assertTrue($feed->first()['has_unviewed']);

        $this->actingAs($customer)->postJson(route('stories.view', $favStory))->assertOk();

        $feedAfter = app(StoryFeedService::class)->feedFor($customer);
        $this->assertFalse($feedAfter->first()['has_unviewed']);

        // Prune expired stories
        $this->artisan('stories:prune')->assertExitCode(0);
        $this->assertSame(2, Story::count());
    }

    public function test_media_optimization_service_converts_uploaded_image_to_webp(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('sample.png', 300, 300);
        $path = app(MediaOptimizationService::class)->storeOptimizedImage($file, 'products', 'public');

        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);
    }
}
