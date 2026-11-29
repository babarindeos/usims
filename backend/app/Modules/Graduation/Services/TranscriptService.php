<?php

namespace App\Modules\Graduation\Services;

use App\Modules\Graduation\Models\DegreeAward;
use App\Modules\Graduation\Models\TranscriptIssue;
use App\Modules\Identity\Models\User;
use App\Modules\Registry\Models\Student;
use App\Modules\Results\Services\AcademicRecord;
use Illuminate\Validation\ValidationException;

/**
 * Official transcripts: published results only, frozen as issued, each with a verification code a
 * third party can check at /verify/{code} without signing in.
 */
class TranscriptService
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private AcademicRecord $record) {}

    public function issue(Student $student, ?string $purpose, ?string $recipient, User $by): TranscriptIssue
    {
        $student->loadMissing(['person', 'programme.orgUnit.parent']);
        $summary = $this->record->summary($student, true);
        if (! $summary['semesters']) {
            throw ValidationException::withMessages(['student' => 'The student has no published results to put on a transcript.']);
        }
        $award = DegreeAward::where('student_id', $student->id)->latest('id')->first();
        $snapshot = [
            'student' => ['name' => $student->person->fullName(), 'matric_no' => $student->matric_no, 'programme' => $student->programme->name,
                'department' => $student->programme->orgUnit?->name, 'faculty' => $student->programme->orgUnit?->parent?->name, 'status' => $student->status,
                'date_of_birth' => $student->person->date_of_birth?->toDateString()],
            'semesters' => collect($summary['semesters'])->map(fn ($s) => [
                'session' => $s['session'], 'semester' => $s['semester'], 'gpa' => $s['gpa'], 'cgpa' => $s['cgpa'],
                'courses' => collect($s['courses'])->map(fn ($c) => ['code' => $c['code'], 'title' => $c['title'], 'units' => $c['units'], 'total' => $c['total'], 'grade' => $c['grade'], 'point' => $c['point']])->all(),
            ])->all(),
            'cgpa' => $summary['cgpa'], 'units_earned' => $summary['units_earned'], 'units_attempted' => $summary['units_attempted'],
            'award' => $award ? ['award' => $award->award, 'programme' => $award->programme_name, 'class' => $award->degree_class, 'award_no' => $award->award_no, 'awarded_on' => $award->awarded_on->toDateString()] : null,
        ];

        return TranscriptIssue::create([
            'student_id' => $student->id, 'verification_code' => $this->code(), 'purpose' => $purpose, 'recipient' => $recipient,
            'snapshot' => $snapshot, 'issued_by' => $by->id, 'issued_at' => now(),
        ]);
    }

    public function revoke(TranscriptIssue $issue, string $reason): TranscriptIssue
    {
        if ($issue->revoked_at) {
            throw ValidationException::withMessages(['transcript' => 'Already revoked.']);
        }
        $issue->update(['revoked_at' => now(), 'revoked_reason' => $reason]);

        return $issue;
    }

    /** What a verifier may see: enough to confirm the document, not the grades. */
    public function verify(string $code): ?array
    {
        $issue = TranscriptIssue::where('verification_code', strtoupper(trim($code)))->first();
        if (! $issue) {
            return null;
        }
        $s = $issue->snapshot;

        return [
            'valid' => $issue->revoked_at === null,
            'revoked_reason' => $issue->revoked_at ? 'This transcript was withdrawn by the university.' : null,
            'name' => $s['student']['name'], 'matric_no' => $s['student']['matric_no'], 'programme' => $s['student']['programme'],
            'cgpa' => $s['cgpa'], 'award' => $s['award'], 'issued_at' => $issue->issued_at->toDateString(), 'recipient' => $issue->recipient,
        ];
    }

    private function code(): string
    {
        do {
            $code = collect(range(1, 12))->map(fn () => self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)])->join('');
            $code = implode('-', str_split($code, 4));
        } while (TranscriptIssue::where('verification_code', $code)->exists());

        return $code;
    }
}
