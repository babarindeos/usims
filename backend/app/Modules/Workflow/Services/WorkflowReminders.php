<?php

namespace App\Modules\Workflow\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Workflow\Models\WorkflowAction;
use App\Modules\Workflow\Models\WorkflowInstance;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reminds the people who can act on an approval once its stage is past due (each stage's
 * `due_in_hours` is configured on the workflow definition), then once a day while it stays overdue.
 *
 * A stage may also escalate: once it has been overdue for its `escalate_after_hours`, holders of its
 * `escalation_permission_code` (in scope of the approval) may decide too, and are told so. The
 * escalation is written to the approval's history. Nothing else about the approval changes.
 */
class WorkflowReminders
{
    public function __construct(private AccessService $access, private NotificationService $notifications) {}

    /** @return array{instances: int, reminders: int, escalated: int} */
    public function sendOverdue(): array
    {
        $escalated = $this->escalate();
        $instances = 0;
        $sent = 0;
        WorkflowInstance::query()->where('status', WorkflowInstance::IN_PROGRESS)->whereNotNull('due_at')->where('due_at', '<', now())
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhereColumn('reminded_at', '<', 'due_at')->orWhere('reminded_at', '<', now()->subDay()))
            ->with(['currentStage', 'definition'])->orderBy('due_at')->limit(500)->get()
            ->each(function (WorkflowInstance $instance) use (&$instances, &$sent) {
                $actors = $this->actorsFor($instance);
                foreach ($actors as $user) {
                    $this->notifications->send('workflow.overdue', $user, $this->variables($instance), '/approvals/'.$instance->uuid);
                }
                $instance->forceFill(['reminded_at' => now()])->saveQuietly();
                $instances++;
                $sent += $actors->count();
            });

        return ['instances' => $instances, 'reminders' => $sent, 'escalated' => $escalated];
    }

    /** Opens overdue stages to their fallback deciders, once per stage visit. */
    public function escalate(): int
    {
        $count = 0;
        WorkflowInstance::query()->where('status', WorkflowInstance::IN_PROGRESS)->whereNull('escalated_at')->whereNotNull('due_at')
            ->whereHas('currentStage', fn ($q) => $q->whereNotNull('escalate_after_hours')->whereNotNull('escalation_permission_code'))
            ->with(['currentStage', 'definition'])->orderBy('due_at')->limit(500)->get()
            ->filter(fn (WorkflowInstance $i) => $i->due_at->copy()->addHours($i->currentStage->escalate_after_hours)->isPast())
            ->each(function (WorkflowInstance $instance) use (&$count) {
                DB::transaction(function () use ($instance) {
                    $instance->forceFill(['escalated_at' => now()])->saveQuietly();
                    WorkflowAction::create([
                        'workflow_instance_id' => $instance->id,
                        'workflow_stage_id' => $instance->current_stage_id,
                        'user_id' => null,
                        'action' => 'escalate',
                        'remarks' => sprintf('Overdue by more than %d hours; holders of %s may now decide.', $instance->currentStage->escalate_after_hours, $instance->currentStage->escalation_permission_code),
                        'from_status' => $instance->status,
                        'to_status' => $instance->status,
                        'reference' => $instance->reference.'-'.str_pad((string) ($instance->actions()->count() + 1), 2, '0', STR_PAD_LEFT),
                    ]);
                });
                foreach ($this->fallbackActors($instance) as $user) {
                    $this->notifications->send('workflow.escalated', $user, $this->variables($instance), '/approvals/'.$instance->uuid);
                }
                $count++;
            });

        return $count;
    }

    /** Active users who may decide at the current stage now: its own deciders, plus the fallback once escalated. */
    public function actorsFor(WorkflowInstance $instance): Collection
    {
        $actors = $this->holders($instance, $instance->currentStage?->permission_code);

        return $instance->escalated_at ? $actors->merge($this->fallbackActors($instance))->unique('id')->values() : $actors;
    }

    private function fallbackActors(WorkflowInstance $instance): Collection
    {
        return $this->holders($instance, $instance->currentStage?->escalation_permission_code);
    }

    private function holders(WorkflowInstance $instance, ?string $permission): Collection
    {
        if (! $permission) {
            return collect();
        }

        return User::query()->where('status', 'active')
            ->whereHas('grants', fn ($g) => $g->effective()->whereHas('role.permissions', fn ($p) => $p->where('code', $permission)))
            ->get()
            ->reject(fn (User $u) => $u->id === $instance->initiated_by && ! $instance->definition->allow_self_approval)
            ->filter(fn (User $u) => $this->access->allows($u, $permission, $instance))
            ->values();
    }

    private function variables(WorkflowInstance $instance): array
    {
        return [
            'reference' => $instance->reference, 'process' => $instance->definition->name, 'stage' => $instance->currentStage->name,
            'due' => $instance->due_at->format('j M Y, H:i'),
        ];
    }
}
