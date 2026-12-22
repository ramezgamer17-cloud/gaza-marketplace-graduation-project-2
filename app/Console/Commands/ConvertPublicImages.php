<?php

namespace App\Console\Commands;

use App\Services\MediaOptimizationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ConvertPublicImages extends Command
{
    protected $signature = 'media:convert-images {--apply : Convert files and update references}';

    protected $description = 'Audit or convert existing public uploads to WebP, retaining private originals';

    private const FIELDS = [
        'users' => ['avatar', 'cover'],
        'vendor_profiles' => ['logo', 'cover'],
        'products' => ['thumbnail', 'images'],
        'vendor_sections' => ['image'],
        'categories' => ['image'],
        'delivery_companies' => ['logo'],
        'site_settings' => ['hero_image'],
        'stories' => ['media_path', 'image', 'processed_path'],
        'messages' => ['attachment_path'],
        'role_upgrade_requests' => ['identity_document'],
        'vendor_purchases' => ['invoice_attachment'],
    ];

    public function handle(MediaOptimizationService $media): int
    {
        $disk = Storage::disk('public');
        $sources = preg_grep('/\.(?:png|jpe?g|gif|bmp|avif)$/i', $disk->allFiles());
        $this->info(count($sources).' legacy images found.');
        if (! $sources || ! $this->option('apply')) {
            return self::SUCCESS;
        }

        $backup = Storage::disk('local');
        $folder = 'media-backups/'.Str::uuid();
        $this->line('Private backup: '.$folder);
        $map = [];
        $before = $after = 0;
        try {
            foreach ($sources as $path) {
                $bytes = $disk->get($path);
                $original = $folder.'/'.$path.'.original';
                if (! $bytes || ! $backup->put($original, $bytes) || $backup->get($original) !== $bytes) {
                    throw new RuntimeException("Backup failed for {$path}");
                }

                $preset = match (explode('/', $path)[0]) {
                    'avatars' => 'avatar',
                    'products' => 'product',
                    'covers', 'site' => 'cover',
                    'stories' => 'story',
                    'verification-docs' => 'document',
                    default => 'default',
                };
                $dir = dirname($path);
                $new = $media->storeOptimizedBytes($bytes, $dir === '.' ? '' : $dir, $preset, 'public');
                $map[$path] = $new;
                $saved = $disk->get($new);
                if (! $saved || ! @imagecreatefromstring($saved)) {
                    throw new RuntimeException("Could not decode {$new}");
                }
                $before += strlen($bytes);
                $after += strlen($saved);
            }

            if (! $backup->put($folder.'/paths.json', json_encode($map, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT))) {
                throw new RuntimeException('Could not back up path mapping.');
            }

            DB::transaction(function () use ($map) {
                foreach (self::FIELDS as $table => $fields) {
                    $rows = DB::table($table)->select('id', ...$fields)->lockForUpdate();
                    if ($table === 'stories') {
                        $rows->where(fn ($q) => $q->whereNull('storage_disk')->orWhere('storage_disk', 'public'));
                    }
                    foreach ($rows->lazyById() as $row) {
                        $changes = [];
                        foreach ($fields as $field) {
                            $value = $row->$field;
                            if ($field === 'images' && $value) {
                                $images = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
                                if (is_array($images)) {
                                    $updated = array_map(fn ($v) => is_string($v) ? ($map[$v] ?? $v) : $v, $images);
                                    if ($updated !== $images) {
                                        $changes[$field] = json_encode($updated, JSON_THROW_ON_ERROR);
                                    }
                                }
                            } elseif (isset($map[$value])) {
                                $changes[$field] = $map[$value];
                            }
                        }
                        if ($changes) {
                            DB::table($table)->where('id', $row->id)->update($changes);
                        }
                    }
                }
            });
        } catch (Throwable $error) {
            $disk->delete(array_values($map));
            throw $error;
        }

        foreach ($map as $old => $new) {
            if ($disk->get($old) !== $backup->get($folder.'/'.$old.'.original') || ! $disk->delete($old)) {
                $this->warn("Retained original {$old}");
            }
        }
        $this->info("Public bytes converted: {$before} -> {$after}");

        return self::SUCCESS;
    }
}
