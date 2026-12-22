<?php

namespace App\Console\Commands;

use App\Models\RoleUpgradeRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class SecureIdentityDocuments extends Command
{
    protected $signature = 'media:secure-documents {--apply : Copy, verify and remove public identity documents}';

    protected $description = 'Move legacy identity documents from public storage to private storage';

    public function handle(): int
    {
        $records = RoleUpgradeRequest::query()->whereNotNull('identity_document')
            ->where('identity_document_disk', 'public')->get();
        $this->info($records->count().' public identity documents found.');
        if (! $this->option('apply')) {
            return self::SUCCESS;
        }

        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $failed = false;
        foreach ($records as $record) {
            $path = $record->identity_document;
            if (! str_starts_with($path, 'verification-docs/') || ! $public->exists($path)) {
                $failed = true;

                continue;
            }
            $bytes = $public->get($path);
            if ($bytes === null || ($private->exists($path) && $private->get($path) !== $bytes)
                || ! $private->put($path, $bytes) || $private->get($path) !== $bytes) {
                $failed = true;

                continue;
            }
            $record->update(['identity_document_disk' => 'local']);
            if (! RoleUpgradeRequest::where('identity_document', $path)->where('identity_document_disk', 'public')->exists()
                && ! $public->delete($path)) {
                $this->warn('A verified public copy could not be removed: '.$path);
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
