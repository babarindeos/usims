<?php

namespace App\Modules\Workflow\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Workflow\Models\WorkflowInstance;
use Illuminate\Support\Collection;

/**
 * Reminds the people who can act on an approval once its stage is past due (each stage's
 * `due_in_hours` is configured on the workflow definition), then once a day while it stays overdue.
 * Reminders change nothing in the approval itself.
 */
class WorkflowReminders
{
    public function __construct(private AccessService $access, private NotificationService $notifications) {}

    /** @return array{instances: int, reminders: int} */
    public function sendOverdue(): array
    {
        $instances = 0;
        $sent = 0;
        WorkflowInstance::query()->where('status', WorkflowInstance::IN_PROGRESS)->whereNotNull('due_at')->where('due_at', '<', now())
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhereColumn('reminded_at', '<', 'due_at')->orWhere('reminded_at', '<', now()->subDay()))
            ->with(['currentStage', 'definition'])->orderBy('due_at')->limit(500)->get()
            ->each(function (WorkflowInstance $instance) use (&$instances, &$sent) {
                $actors = $this->actorsFor($instance);
                foreach ($actors as $user) {
                    $this->notifications->send('workflow.overdue', $user, [
                        'reference' => $instance->reference, 'process' => $instance->definition->name, 'stage' => $instance->currentStage->name,
                        'due' => $instance->due_at->format('j M Y, H:i'),
                    ], '/approvals/'.$instance->uuid);
                }
                $instance->forceFill(['reminded_at' => now()])->saveQuietly();
                $instances++;
                $sent += $actors->count();
            });

        return ['instances' => $instances, 'reminders' => $sent];
    }

    /** Active users whose grants allow them to decide at the current stage, in scope of this approval. */
    public function actorsFor(WorkflowInstance $instance): Collection
    {
        $stage = $instance->currentStage;
        if (! $stage) {
            return collect();
        }

        return User::query()->where('status', 'active')
            ->whereHas('grants', fn ($g) => $g->effective()->whereHas('role.permissions', fn ($p) => $p->where('code', $stage->permission_code)))
            ->get()
            ->reject(fn (User $u) => $u->id === $instance->initiated_by && ! $instance->definition->allow_self_approval)
            ->filter(fn (User $u) => $this->access->allows($u, $stage->permission_code, $instance))
            ->values();
    }
}
