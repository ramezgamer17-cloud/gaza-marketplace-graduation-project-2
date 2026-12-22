<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicMediaTest extends TestCase
{
    public function test_public_media_uses_the_disk_without_a_symlink(): void
    {
        $disk = Storage::fake('public', ['url' => config('filesystems.disks.public.url')]);
        $disk->put('covers/example.webp', 'image contents');
        $this->assertSame('/media/public/covers/example.webp', $disk->url('covers/example.webp'));
        $this->get('/media/public/covers/example.webp')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_private_and_raw_files_are_not_served(): void
    {
        $disk = Storage::fake('public');
        $disk->put('verification-docs/identity.webp', 'private');
        $disk->put('stories/videos/raw/source.mp4', 'raw');
        $this->get('/media/public/verification-docs/identity.webp')->assertNotFound();
        $this->get('/media/public/stories/videos/raw/source.mp4')->assertNotFound();
    }
}
