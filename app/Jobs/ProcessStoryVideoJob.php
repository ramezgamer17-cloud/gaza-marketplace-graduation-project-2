<?php

namespace App\Jobs;

use App\Models\Story;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Throwable;

class ProcessStoryVideoJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public Story $story)
    {
        $this->onQueue((string) config('media.video.queue', 'default'));
    }

    public function handle(): void
    {
        $story = $this->story->fresh();
        if (! $story || ! $story->isVideo() || $story->processing_status !== Story::STATUS_PROCESSING) {
            return;
        }

        $disk = $story->storage_disk ?: config('media.disk', 'public');
        $sourcePath = $story->media_path;

        if (! $sourcePath || ! Storage::disk($disk)->exists($sourcePath)) {
            $story->update(['processing_status' => Story::STATUS_FAILED]);

            return;
        }

        $ffmpeg = (string) config('media.video.ffmpeg_bin', 'ffmpeg');

        if (! $this->hasFfmpeg($ffmpeg)) {
            // لا يتوفر FFmpeg في بيئة التطوير المحلية — نعتمد الملف الأصلي المفحوص بدون حظر
            $story->update([
                'processed_path' => $sourcePath,
                'processing_status' => Story::STATUS_READY,
            ]);

            return;
        }

        $tempInput = tempnam(sys_get_temp_dir(), 'story_in_');
        $tempOutput = tempnam(sys_get_temp_dir(), 'story_out_');

        try {
            file_put_contents($tempInput, Storage::disk($disk)->get($sourcePath));

            $maxDuration = (int) config('media.story.max_video_duration_seconds', 30);
            $targetHeight = (int) config('media.video.target_height', 720);

            $process = new Process([
                $ffmpeg,
                '-y',
                '-i', $tempInput,
                '-t', (string) $maxDuration,
                '-vf', "scale=-2:'min({$targetHeight},ih)'",
                '-c:v', 'libx264',
                '-preset', 'veryfast',
                '-crf', '26',
                '-c:a', 'aac',
                '-b:a', '96k',
                '-movflags', '+faststart',
                '-f', 'mp4',
                $tempOutput,
            ]);
            $process->setTimeout(90);
            $process->run();

            if (! $process->isSuccessful() || ! file_exists($tempOutput) || filesize($tempOutput) === 0) {
                Log::warning('FFmpeg story transcoding failed', [
                    'story_id' => $story->id,
                    'error' => $process->getErrorOutput(),
                ]);

                $story->update([
                    'processed_path' => $sourcePath,
                    'processing_status' => Story::STATUS_READY,
                ]);

                return;
            }

            $processedRelative = 'stories/videos/'.Str::random(32).'.mp4';
            if (! Storage::disk($disk)->put($processedRelative, file_get_contents($tempOutput))) {
                throw new \RuntimeException('Could not store processed video.');
            }

            $story->update([
                'media_path' => $processedRelative,
                'processed_path' => $processedRelative,
                'file_size_bytes' => filesize($tempOutput) ?: $story->file_size_bytes,
                'processing_status' => Story::STATUS_READY,
            ]);
            if (str_starts_with($sourcePath, 'stories/videos/raw/')) {
                rescue(fn () => Storage::disk($disk)->delete($sourcePath));
            }
        } catch (Throwable $e) {
            Log::error('ProcessStoryVideoJob exception', [
                'story_id' => $story->id,
                'message' => $e->getMessage(),
            ]);

            $story->update([
                'processed_path' => $sourcePath,
                'processing_status' => Story::STATUS_READY,
            ]);
        } finally {
            if (is_string($tempInput) && file_exists($tempInput)) {
                @unlink($tempInput);
            }
            if (is_string($tempOutput) && file_exists($tempOutput)) {
                @unlink($tempOutput);
            }
        }
    }

    protected function hasFfmpeg(string $binary): bool
    {
        try {
            $process = new Process([$binary, '-version']);
            $process->setTimeout(5);
            $process->run();

            return $process->isSuccessful();
        } catch (Throwable) {
            return false;
        }
    }
}
