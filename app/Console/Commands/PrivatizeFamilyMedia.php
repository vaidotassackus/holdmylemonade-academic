<?php

namespace App\Console\Commands;

use App\Models\Submission;
use App\Models\User;
use App\Support\PrivateMedia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PrivatizeFamilyMedia extends Command
{
    protected $signature = 'media:privatize {--apply : Copy, verify and remove public originals after blocking public URLs}';

    protected $description = 'Audit or migrate family media to private storage (run under maintenance with public URLs blocked)';

    public function handle(): int
    {
        if ($this->option('apply') && app()->environment('production') && ! app()->isDownForMaintenance()) {
            $this->error('Enable maintenance mode before applying the production migration.');

            return self::FAILURE;
        }

        $public = Storage::disk('public');
        $private = Storage::disk('private_media');
        $files = array_merge($public->allFiles('avatars'), $public->allFiles('evidence'));
        $referenced = User::whereNotNull('avatar_path')->pluck('avatar_path')
            ->merge(Submission::whereNotNull('evidence_path')->pluck('evidence_path'))
            ->filter(fn ($path) => $path !== '')->unique();

        // Complete preflight before mutating anything, including orphaned uploads.
        foreach (array_unique(array_merge($files, $referenced->all())) as $path) {
            if (! PrivateMedia::validPath($path)) {
                $this->error('Unsupported media path; migration stopped without changing files.');

                return self::FAILURE;
            }
            foreach ([$public, $private] as $disk) {
                $root = realpath($disk->path(''));
                $resolved = realpath($disk->path($path));
                if (is_link($disk->path($path)) || ($resolved && (! $root || ! str_starts_with($resolved, $root.DIRECTORY_SEPARATOR)))) {
                    $this->error('Unsafe media link; migration stopped.');

                    return self::FAILURE;
                }
            }
            if (! $public->exists($path) && ! $private->exists($path)) {
                $this->error('A referenced media file is missing; migration stopped.');

                return self::FAILURE;
            }
            if ($public->exists($path) && $private->exists($path)
                && hash_file('sha256', $public->path($path)) !== hash_file('sha256', $private->path($path))) {
                $this->error('Private destination conflict; migration stopped.');

                return self::FAILURE;
            }
        }

        $this->info('Referenced: '.$referenced->count().'; public files: '.count($files));
        if (! $this->option('apply')) {
            $this->info('Dry run passed. No files changed.');

            return self::SUCCESS;
        }

        // Never remove a public original until ALL private copies verify.
        foreach ($files as $path) {
            if (! $private->exists($path)) {
                $stream = $public->readStream($path);
                try {
                    if (! is_resource($stream) || ! $private->put($path, $stream)) {
                        throw new RuntimeException('Private media copy failed.');
                    }
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            }
            if (hash_file('sha256', $public->path($path)) !== hash_file('sha256', $private->path($path))) {
                throw new RuntimeException('Private media checksum mismatch; originals retained.');
            }
        }
        foreach ($files as $path) {
            if (! $public->delete($path)) {
                throw new RuntimeException('Could not remove a public original. Keep public URLs blocked.');
            }
        }
        $this->info('Verified private copies; public originals removed. Database paths unchanged.');

        return self::SUCCESS;
    }
}
