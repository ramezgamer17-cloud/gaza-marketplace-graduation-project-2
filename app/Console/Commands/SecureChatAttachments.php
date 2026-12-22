<?php

namespace App\Console\Commands;

use App\Models\Message;
use App\Services\MediaOptimizationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SecureChatAttachments extends Command
{
    protected $signature = 'media:secure-chat-attachments {--apply : Copy, verify and remove public chat attachments}';

    protected $description = 'Move public chat attachments to private storage';

    public function handle(MediaOptimizationService $media): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $paths = $public->allFiles('chat-attachments');
        $legacy = Message::whereNotNull('attachment_path')->where(function ($query) {
            $query->where('attachment_disk', 'public')->orWhereNull('attachment_disk');
        });
        $this->info(count($paths).' public chat files; '.$legacy->count().' legacy messages.');
        if (! $this->option('apply')) {
            return self::SUCCESS;
        }

        $failed = false;
        foreach ($paths as $path) {
            $bytes = $public->get($path);
            if ($bytes === null) {
                $failed = true;

                continue;
            }
            $destination = $path;
            if (! str_ends_with(strtolower($path), '.webp')) {
                $backup = 'chat-attachment-originals/'.$path;
                if (($private->exists($backup) && $private->get($backup) !== $bytes)
                    || ! $private->put($backup, $bytes) || $private->get($backup) !== $bytes) {
                    $failed = true;

                    continue;
                }
                $bytes = $media->encodeWebp($bytes);
                $destination = preg_replace('/\.[^.\/]+$/', '', $path).'.webp';
            }
            if ($bytes === null || ($private->exists($destination) && $private->get($destination) !== $bytes)
                || ! $private->put($destination, $bytes) || $private->get($destination) !== $bytes) {
                $failed = true;

                continue;
            }
            DB::transaction(function () use ($path, $destination) {
                Message::where('attachment_path', $path)->where(function ($query) {
                    $query->where('attachment_disk', 'public')->orWhereNull('attachment_disk');
                })->update(['attachment_path' => $destination, 'attachment_disk' => 'local']);
            });
            if (! $public->delete($path)) {
                $this->warn('Could not remove a verified public copy: '.$path);
                $failed = true;
            }
        }
        if ($legacy->exists()) {
            $this->warn('Some legacy messages have missing or unexpected attachment paths.');
            $failed = true;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
