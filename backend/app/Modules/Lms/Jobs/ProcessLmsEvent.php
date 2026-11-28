<?php

namespace App\Modules\Lms\Jobs;

use App\Modules\Lms\Services\LmsSyncProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Processes one outbox row; failures are rescheduled by the processor, so the job itself never retries. */
class ProcessLmsEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $eventId) {}

    public function handle(LmsSyncProcessor $processor): void
    {
        $processor->processById($this->eventId);
    }
}
