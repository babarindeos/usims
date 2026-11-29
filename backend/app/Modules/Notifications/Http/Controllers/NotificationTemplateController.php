<?php

namespace App\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Models\NotificationTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Wording of the messages USIMS sends (PRD Part 18). Changes are audited; codes and channels are fixed by the system. */
class NotificationTemplateController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('settings.manage');

        return response()->json(['data' => NotificationTemplate::with('editor:id,name')->orderBy('code')->orderBy('channel')->get()->map(fn ($t) => $this->row($t))]);
    }

    public function update(Request $request, NotificationTemplate $template): JsonResponse
    {
        Gate::authorize('settings.manage');
        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:200'], 'body' => ['required', 'string', 'max:5000'], 'active' => ['sometimes', 'boolean'],
        ]);
        $allowed = $template->allowedVariables();
        $unknown = array_diff([...NotificationTemplate::placeholders($data['subject'] ?? ''), ...NotificationTemplate::placeholders($data['body'])], $allowed);
        if ($unknown) {
            throw ValidationException::withMessages(['body' => 'Unknown placeholder(s): '.implode(', ', array_map(fn ($v) => '{{ '.$v.' }}', $unknown)).'. Available: '.(implode(', ', $allowed) ?: 'none').'.']);
        }
        if ($template->mandatory && ($data['active'] ?? true) === false) {
            throw ValidationException::withMessages(['active' => 'This message is required for the system to work and cannot be switched off.']);
        }
        $template->update($data + ['variables' => $allowed, 'updated_by' => $request->user()->id]);

        return response()->json(['data' => $this->row($template->fresh('editor'))]);
    }

    private function row(NotificationTemplate $t): array
    {
        return ['id' => $t->id, 'code' => $t->code, 'channel' => $t->channel, 'subject' => $t->subject, 'body' => $t->body, 'mandatory' => $t->mandatory, 'active' => $t->active,
            'variables' => $t->allowedVariables(), 'updated_at' => $t->updated_at?->toIso8601String(), 'updated_by' => $t->editor?->name];
    }
}
