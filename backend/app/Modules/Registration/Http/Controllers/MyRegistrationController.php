<?php

namespace App\Modules\Registration\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Institution\Models\AcademicSession;
use App\Modules\Institution\Models\Semester;
use App\Modules\Registration\Http\Resources\RegistrationResource;
use App\Modules\Registration\Models\CourseRegistration;
use App\Modules\Registration\Services\RegistrationRules;
use App\Modules\Registration\Services\RegistrationService;
use App\Modules\Registry\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** The student's own course registration (PRD 11.3 to 11.7). */
class MyRegistrationController extends Controller
{
    public const DETAIL = ['items.course', 'items.offering', 'semester', 'session', 'student.person', 'student.programme.orgUnit', 'changes', 'history.user'];

    public function __construct(private RegistrationService $registrations, private RegistrationRules $rules) {}

    public function show(Request $request): JsonResponse
    {
        $student = $this->student($request);
        $semester = $request->query('semester') ? Semester::findOrFail((int) $request->query('semester')) : $this->currentSemester();
        if (! $semester) {
            return response()->json(['data' => ['student' => $this->studentSummary($student), 'semester' => null, 'semesters' => []]]);
        }
        $registration = CourseRegistration::where('student_id', $student->id)->where('semester_id', $semester->id)->first();
        $window = $registration?->status === 'approved' ? 'add_drop' : 'registration';

        return response()->json(['data' => [
            'student' => $this->studentSummary($student),
            'semester' => ['id' => $semester->id, 'name' => $semester->name, 'session' => $semester->session->name,
                'registration_opens_on' => $semester->registration_opens_on?->toDateString(), 'registration_closes_on' => $semester->registration_closes_on?->toDateString(),
                'add_drop_opens_on' => $semester->add_drop_opens_on?->toDateString(), 'add_drop_closes_on' => $semester->add_drop_closes_on?->toDateString()],
            'semesters' => Semester::where('academic_session_id', $semester->academic_session_id)->orderBy('sequence')->get(['id', 'name']),
            'eligibility' => $this->rules->eligibility($student, $semester, $window),
            'limits' => $registration?->min_units !== null || $registration?->max_units !== null ? ['min' => $registration->min_units, 'max' => $registration->max_units] : $this->rules->limits($student),
            'catalogue' => $this->rules->catalogue($student, $semester)->map(fn ($r) => collect($r)->except('offering')->all() + ['offering' => $r['offering'] ? collect($r['offering'])->except('pk')->all() : null]),
            'registration' => $registration ? (new RegistrationResource($registration->load(self::DETAIL)))->resolve() : null,
        ]]);
    }

    public function select(Request $request, Semester $semester): JsonResponse
    {
        $student = $this->student($request);
        $data = $request->validate(['offerings' => ['present', 'array', 'max:40'], 'offerings.*' => ['string']]);
        $registration = $this->registrations->select($this->registrations->open($student, $semester), $data['offerings']);

        return response()->json(['data' => (new RegistrationResource($registration->load(self::DETAIL)))->resolve()]);
    }

    public function submit(Request $request, Semester $semester): JsonResponse
    {
        $student = $this->student($request);
        $registration = CourseRegistration::where('student_id', $student->id)->where('semester_id', $semester->id)->firstOrFail();
        $registration = $this->registrations->submit($registration, $request->user());

        return response()->json(['data' => (new RegistrationResource($registration->refresh()->load(self::DETAIL)))->resolve()]);
    }

    public function change(Request $request, Semester $semester): JsonResponse
    {
        $student = $this->student($request);
        $data = $request->validate([
            'add' => ['array', 'max:10'], 'add.*' => ['string'], 'drop' => ['array', 'max:10'], 'drop.*' => ['integer'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $registration = CourseRegistration::where('student_id', $student->id)->where('semester_id', $semester->id)->firstOrFail();
        $this->registrations->requestChange($registration, $data['add'] ?? [], $data['drop'] ?? [], $data['reason'], $request->user());

        return response()->json(['data' => (new RegistrationResource($registration->refresh()->load(self::DETAIL)))->resolve()]);
    }

    private function student(Request $request): Student
    {
        Gate::authorize('registration.register');

        return Student::with(['programme.orgUnit', 'curriculum', 'person'])->where('person_id', $request->user()->person_id)
            ->whereIn('status', ['matriculated', 'active', 'suspended', 'deferred'])->latest('id')->first()
            ?? throw ValidationException::withMessages(['student' => 'Only students can register for courses.']);
    }

    private function studentSummary(Student $s): array
    {
        return ['matric_no' => $s->matric_no, 'name' => $s->person->fullName(), 'programme' => $s->programme->name, 'level' => $s->current_level, 'status' => $s->status];
    }

    /** The current session's semester whose dates contain today, else its first semester that is not closed. */
    public static function currentSemester(): ?Semester
    {
        $session = AcademicSession::where('is_current', true)->first();
        if (! $session) {
            return null;
        }
        $semesters = Semester::with('session')->where('academic_session_id', $session->id)->orderBy('sequence')->get();

        return $semesters->first(fn ($s) => today()->between($s->starts_on, $s->ends_on))
            ?? $semesters->first(fn ($s) => $s->status !== 'closed') ?? $semesters->first();
    }
}
