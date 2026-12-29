<?php

namespace App\Jobs;

use App\Services\MediaService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessMediaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $assetId, public ?int $jobId = null) {}

    public function handle(MediaService $media): void
    {
        $media->process($this->assetId, $this->jobId);
    }
}
