<?php

namespace Modules\Entity\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class DeleteFilesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @param  array<string, array<int, string>>  $filesByDisk
     */
    public function __construct(public array $filesByDisk) {}

    public function handle(): void
    {
        foreach ($this->filesByDisk as $disk => $paths) {
            if (! empty($paths)) {
                Storage::disk($disk)->delete($paths);
            }
        }
    }
}
