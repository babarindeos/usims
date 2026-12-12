<?php

namespace App\Modules\Lms\Services;

use App\Modules\Lms\Jobs\ProcessLmsEvent;
use App\Modules\Lms\Models\LmsSyncEvent;
use Illuminate\Support\Facades\DB;

/** Records integration work and hands it to the queue once the surrounding transaction commits. */
class LmsOutbox
{
    public function record(string $type, string $summary, array $payload): LmsSyncEvent
    {
        $event = LmsSyncEvent::create(['type' => $type, 'summary' => mb_substr($summary, 0, 255), 'payload' => $payload, 'status' => 'pending', 'next_attempt_at' => now()]);
        DB::afterCommit(fn () => ProcessLmsEvent::dispatch($event->id));

        return $event;
    }
}
