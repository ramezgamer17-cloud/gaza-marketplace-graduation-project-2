<?php

namespace App\Console\Commands;

use App\Models\Story;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneExpiredStories extends Command
{
    protected $signature = 'stories:prune';

    protected $description = 'حذف القصص المنتهية بعد 24 ساعة وتنظيف ملفات الوسائط المرتبطة بها';

    public function handle(): int
    {
        $expired = Story::query()->where('expires_at', '<=', now())->get();
        $count = 0;

        foreach ($expired as $story) {
            $disk = $story->storage_disk ?: config('media.disk', 'public');
            foreach (array_filter([$story->image, $story->media_path, $story->processed_path]) as $path) {
                if (! str_starts_with($path, 'http')) {
                    Storage::disk($disk)->delete($path);
                }
            }
            $story->delete();
            $count++;
        }

        $this->info("Pruned {$count} expired stories.");

        return self::SUCCESS;
    }
}
