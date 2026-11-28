<?php

namespace App\Modules\Lms\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Institution\Models\Setting;
use App\Modules\Lms\Jobs\ProcessLmsEvent;
use App\Modules\Lms\Models\LmsCourseMap;
use App\Modules\Lms\Models\LmsSyncEvent;
use App\Modules\Lms\Models\LmsUserMap;
use App\Modules\Lms\Services\LmsReconciler;
use App\Modules\Lms\Services\LmsSettings;
use App\Modules\Lms\Services\MoodleClient;
use App\Modules\Lms\Services\MoodleException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Integrations > Moodle (PRD 12.13): connection, mapping counts, sync queue, retries and policy. */
class MoodleController extends Controller
{
    public function __construct(private MoodleClient $moodle, private LmsSettings $settings) {}

    public function status(Request $request): JsonResponse
    {
        Gate::authorize('integrations.view');
        $connection = ['configured' => $this->moodle->isConfigured(), 'checked' => false, 'ok' => null, 'site' => null, 'error' => null];
        if ($connection['configured'] && $request->boolean('check')) {
            try {
                $info = $this->moodle->siteInfo();
                $connection = ['configured' => true, 'checked' => true, 'ok' => true, 'site' => ['name' => $info['sitename'] ?? null, 'release' => $info['release'] ?? null, 'url' => $info['siteurl'] ?? null, 'functions' => count($info['functions'] ?? [])], 'error' => null];
            } catch (MoodleException $e) {
                $connection = ['configured' => true, 'checked' => true, 'ok' => false, 'site' => null, 'error' => $e->getMessage()];
            }
        }
        $counts = LmsSyncEvent::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return response()->json(['data' => [
            'connection' => $connection,
            'mapped' => [
                'students' => LmsUserMap::where('kind', 'student')->whereNotNull('moodle_user_id')->count(),
                'staff' => LmsUserMap::where('kind', 'staff')->whereNotNull('moodle_user_id')->count(),
                'courses' => LmsCourseMap::whereNotNull('moodle_course_id')->count(),
            ],
            'events' => ['pending' => (int) ($counts['pending'] ?? 0) + (int) ($counts['processing'] ?? 0), 'succeeded' => (int) ($counts['succeeded'] ?? 0), 'failed' => (int) ($counts['failed'] ?? 0)],
            'last_success_at' => LmsSyncEvent::max('succeeded_at'),
            'settings' => $this->settings->all(),
        ]]);
    }

    public function events(Request $request): JsonResponse
    {
        Gate::authorize('integrations.view');
        $page = LmsSyncEvent::query()->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('type'), fn ($q, $t) => $q->where('type', $t))
            ->orderByDesc('id')->paginate(min((int) $request->query('per_page', 50), 200));

        return response()->json([
            'data' => collect($page->items())->map(fn ($e) => $e->only(['uuid', 'type', 'summary', 'status', 'attempts', 'last_error', 'result']) + [
                'created_at' => $e->created_at->toIso8601String(), 'next_attempt_at' => $e->next_attempt_at?->toIso8601String(), 'succeeded_at' => $e->succeeded_at?->toIso8601String(),
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** Puts failed rows (one, or all) back in the queue. Handlers look up Moodle first, so a retry never duplicates. */
    public function retry(Request $request, ?LmsSyncEvent $event = null): JsonResponse
    {
        Gate::authorize('integrations.manage');
        $query = LmsSyncEvent::where('status', 'failed')->when($event, fn ($q) => $q->whereKey($event->id));
        $ids = $query->pluck('id');
        LmsSyncEvent::whereIn('id', $ids)->update(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now()]);
        $ids->each(fn ($id) => ProcessLmsEvent::dispatch($id));

        return response()->json(['data' => ['requeued' => $ids->count()]]);
    }

    public function reconcile(LmsReconciler $reconciler): JsonResponse
    {
        Gate::authorize('integrations.manage');

        return response()->json(['data' => $reconciler->run()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        Gate::authorize('integrations.manage');
        $data = $request->validate([
            'lms_provision_statuses' => ['sometimes', 'array', 'min:1'], 'lms_provision_statuses.*' => [Rule::in(['matriculated', 'active'])],
            'lms_drop_action' => ['sometimes', Rule::in(['suspend', 'unenrol'])],
            'lms_role_map' => ['sometimes', 'array'], 'lms_role_map.*' => ['nullable', 'string', 'max:40'],
            'lms_role_ids' => ['sometimes', 'array'], 'lms_role_ids.*' => ['integer', 'min:1'],
            'lms_course_category_id' => ['sometimes', 'integer', 'min:1'],
            'lms_auth' => ['sometimes', Rule::in(['oauth2', 'manual', 'oidc', 'cas', 'ldap', 'saml2'])],
            'lms_max_attempts' => ['sometimes', 'integer', 'between:1,20'],
        ]);
        foreach ($data as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        return response()->json(['data' => $this->settings->all()]);
    }
}
