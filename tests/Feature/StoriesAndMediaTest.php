<?php

namespace Tests\Feature;

use App\Jobs\ProcessStoryVideoJob;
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
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class StoriesAndMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_video_story_keeps_an_audio_track_after_processing(): void
    {
        $finder = new ExecutableFinder;
        $ffmpeg = $finder->find('ffmpeg');
        $probe = $finder->find('ffprobe');
        if (! $ffmpeg || ! $probe) {
            $this->markTestSkipped('Requires FFmpeg and FFprobe.');
        }
        config(['media.video.ffmpeg_bin' => $ffmpeg]);
        $disk = Storage::fake('public');
        $raw = 'stories/videos/raw/demo.mp4';
        $disk->makeDirectory('stories/videos/raw');
        (new Process([
            $ffmpeg, '-y', '-f', 'lavfi', '-i', 'color=color=green:size=480x320:duration=1',
            '-f', 'lavfi', '-i', 'sine=frequency=440:duration=1', '-c:v', 'libx264', '-c:a', 'aac', $disk->path($raw),
        ]))->mustRun();
        $story = Story::create([
            'vendor_id' => User::factory()->create()->id, 'media_type' => Story::TYPE_VIDEO,
            'storage_disk' => 'public', 'media_path' => $raw, 'processing_status' => Story::STATUS_PROCESSING,
        ]);
        (new ProcessStoryVideoJob($story))->handle();
        $this->assertSame(Story::STATUS_READY, $story->refresh()->processing_status);
        $disk->assertMissing($raw);
        $streams = (new Process([
            $probe, '-v', 'error', '-show_entries', 'stream=codec_name', '-of', 'csv=p=0', $disk->path($story->media_path),
        ]))->mustRun()->getOutput();
        $this->assertStringContainsString('h264', $streams);
        $this->assertStringContainsString('aac', $streams);
    }

    public function test_legacy_conversion_updates_gallery_and_shared_references_and_keeps_backup(): void
    {
        $disk = Storage::fake('public');
        $backup = Storage::fake('local');
        $png = UploadedFile::fake()->image('old.png')->get();
        $disk->put('products/old.png', $png);
        $disk->put('products/old.webp', 'unrelated');
        $product = \App\Models\Product::createQuietly([
            'user_id' => User::factory()->create()->id, 'name' => 'مثال', 'slug' => 'demo',
            'price' => 4, 'stock' => 3, 'thumbnail' => 'products/old.png', 'images' => ['products/old.png'],
        ]);

        $this->artisan('media:convert-images')->assertSuccessful();
        $disk->assertExists('products/old.png');
        $this->artisan('media:convert-images --apply')->assertSuccessful();
        $product->refresh();
        $this->assertSame('image/webp', $disk->mimeType($product->thumbnail));
        $this->assertSame([$product->thumbnail], $product->images);
        $this->assertSame('unrelated', $disk->get('products/old.webp'));
        $disk->assertMissing('products/old.png');
        $original = collect($backup->allFiles())->first(fn ($file) => str_ends_with($file, '.original'));
        $this->assertSame($png, $backup->get($original));
        $this->artisan('media:convert-images --apply')->expectsOutput('0 legacy images found.')->assertSuccessful();
    }

    public function test_invalid_bytes_never_fall_back_to_the_original_format(): void
    {
        $disk = Storage::fake('public');
        try {
            app(MediaOptimizationService::class)->storeOptimizedBytes('not an image', 'products');
            $this->fail('Invalid media should not be stored.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertEmpty($disk->allFiles());
        }
    }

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
        $path = app(MediaOptimizationService::class)->storeOptimizedImage($file, 'products', 'product', 'public');

        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_large_raster_is_rejected_before_decoding(): void
    {
        Storage::fake('public');
        // A PNG header describes a large raster without allocating one in the test.
        $header = pack('NNCCCCC', 3000, 2000, 8, 2, 0, 0, 0);
        $bytes = "\x89PNG\r\n\x1a\n".pack('N', strlen($header)).'IHDR'.$header.pack('N', crc32('IHDR'.$header));
        $media = app(MediaOptimizationService::class);

        $this->assertNull($media->encodeWebp($bytes, 'cover'));
        try {
            $media->storeOptimizedBytes($bytes, 'covers', 'cover', 'public', 'cover');
            $this->fail('An oversized raster must be rejected.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('cover', $exception->errors());
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
