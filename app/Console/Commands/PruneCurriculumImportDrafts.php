<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class PruneCurriculumImportDrafts extends Command
{
    protected $signature = 'curriculum:prune-import-drafts';
    protected $description = 'Remove expired temporary PDF previews; retain all saved curriculum sources.';

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $count = 0;
        foreach ($disk->files('curriculum-imports/drafts') as $path) {
            $token = pathinfo($path, PATHINFO_FILENAME);
            if (! preg_match('/^[0-9a-f-]{36}\.pdf$/', basename($path))) {
                continue;
            }
            if ($disk->lastModified($path) < now()->subHours(3)->timestamp && ! Cache::has('curriculum-import:'.$token)) {
                if ($disk->delete($path)) {
                    $count++;
                }
            }
        }
        $this->info('Removed '.$count.' expired import preview(s).');

        return self::SUCCESS;
    }
}
