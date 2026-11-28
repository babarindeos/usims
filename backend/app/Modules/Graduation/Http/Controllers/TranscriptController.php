<?php

namespace App\Modules\Graduation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Graduation\Models\TranscriptIssue;
use App\Modules\Graduation\Services\TranscriptService;
use App\Modules\Registry\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Official transcripts and their public verification (PRD 14.3). */
class TranscriptController extends Controller
{
    public function __construct(private TranscriptService $transcripts) {}

    public function index(Student $student): JsonResponse
    {
        Gate::authorize('transcripts.issue', $student);

        return response()->json(['data' => TranscriptIssue::with('issuer')->where('student_id', $student->id)->orderByDesc('id')->get()->map(fn ($t) => $this->row($t))]);
    }

    public function issue(Request $request, Student $student): JsonResponse
    {
        Gate::authorize('transcripts.issue', $student);
        $data = $request->validate(['purpose' => ['nullable', 'string', 'max:255'], 'recipient' => ['nullable', 'string', 'max:255']]);
        $issue = $this->transcripts->issue($student, $data['purpose'] ?? null, $data['recipient'] ?? null, $request->user());

        return response()->json(['data' => $this->row($issue->load('issuer')) + ['snapshot' => $issue->snapshot]], 201);
    }

    public function show(TranscriptIssue $transcript): JsonResponse
    {
        Gate::authorize('transcripts.issue', $transcript);

        return response()->json(['data' => $this->row($transcript->load('issuer')) + ['snapshot' => $transcript->snapshot]]);
    }

    public function revoke(Request $request, TranscriptIssue $transcript): JsonResponse
    {
        Gate::authorize('transcripts.issue', $transcript);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        return response()->json(['data' => $this->row($this->transcripts->revoke($transcript, $data['reason'])->load('issuer'))]);
    }

    /** Public: no sign-in. Unknown codes get the same 404 as malformed ones. */
    public function verify(string $code): JsonResponse
    {
        $result = $this->transcripts->verify($code);
        abort_unless($result, 404, 'No transcript was issued with this code.');

        return response()->json(['data' => $result]);
    }

    private function row(TranscriptIssue $t): array
    {
        return [
            'id' => $t->uuid, 'verification_code' => $t->verification_code, 'purpose' => $t->purpose, 'recipient' => $t->recipient,
            'issued_at' => $t->issued_at->toIso8601String(), 'issued_by' => $t->issuer?->name, 'revoked_at' => $t->revoked_at?->toIso8601String(), 'revoked_reason' => $t->revoked_reason,
        ];
    }
}
