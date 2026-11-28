<?php

namespace App\Modules\Exams\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Exams\Models\ExamInvigilator;
use App\Modules\Exams\Models\ExamPaper;
use App\Modules\Exams\Models\ExamVenue;
use App\Modules\Exams\Services\ExamTimetable;
use App\Modules\Institution\Models\OrgUnit;
use App\Modules\Institution\Models\Semester;
use App\Modules\Offerings\Models\CourseOffering;
use App\Modules\Registration\Models\CourseRegistrationItem;
use App\Modules\Registration\Services\RegistrationService;
use App\Modules\Registry\Models\Student;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Examination venues and timetable (PRD 13.1). */
class ExamController extends Controller
{
    public function __construct(private ExamTimetable $timetable) {}

    public function venues(): JsonResponse
    {
        Gate::any(['exams.view', 'exams.manage']) || abort(403);

        return response()->json(['data' => ExamVenue::with('orgUnit')->orderBy('code')->get()->map(fn ($v) => $v->only(['id', 'code', 'name', 'capacity', 'active']) + ['org_unit' => $v->orgUnit?->name])]);
    }

    public function saveVenue(Request $request, ?ExamVenue $venue = null): JsonResponse
    {
        Gate::authorize('exams.manage');
        $data = $request->validate([
            'code' => [$venue ? 'prohibited' : 'required', 'string', 'max:30', 'unique:exam_venues,code'], 'name' => [$venue ? 'sometimes' : 'required', 'string', 'max:255'],
            'capacity' => [$venue ? 'sometimes' : 'required', 'integer', 'min:1', 'max:100000'], 'org_unit_id' => ['nullable', 'string', 'exists:org_units,uuid'], 'active' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('org_unit_id', $data)) {
            $data['org_unit_id'] = $data['org_unit_id'] ? OrgUnit::where('uuid', $data['org_unit_id'])->value('id') : null;
        }
        if (isset($data['code'])) {
            $data['code'] = strtoupper($data['code']);
        }
        $venue ??= new ExamVenue;
        $venue->fill($data)->save();

        return response()->json(['data' => $venue->only(['id', 'code', 'name', 'capacity', 'active'])], $request->isMethod('post') ? 201 : 200);
    }

    public function index(Request $request, Semester $semester): JsonResponse
    {
        Gate::any(['exams.view', 'exams.manage']) || abort(403);
        $papers = ExamPaper::with(['offering.course', 'offering.orgUnit', 'venue', 'invigilators.staff.person'])->where('semester_id', $semester->id)->orderBy('starts_at')->get();
        $scheduled = $papers->pluck('course_offering_id');
        $unscheduled = CourseOffering::with('course')->where('semester_id', $semester->id)->where('status', 'published')->whereNotIn('id', $scheduled)->get();

        return response()->json(['data' => [
            'semester' => ['id' => $semester->id, 'name' => $semester->name, 'session' => $semester->session->name, 'starts_on' => $semester->starts_on->toDateString(), 'ends_on' => $semester->ends_on->toDateString()],
            'papers' => $papers->map(fn ($p) => $this->paper($p)),
            'unscheduled' => $unscheduled->map(fn ($o) => ['offering_id' => $o->uuid, 'code' => $o->course->code, 'title' => $o->course->title, 'group' => $o->group_code, 'students' => $this->timetable->students($o->id)->count()])->values(),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('exams.manage');
        $data = $this->validated($request, true);
        $offering = CourseOffering::with('semester')->where('uuid', $data['offering_id'])->firstOrFail();
        if ($offering->status !== 'published') {
            throw ValidationException::withMessages(['offering_id' => 'Only published offerings are examined.']);
        }
        if (ExamPaper::where('course_offering_id', $offering->id)->exists()) {
            throw ValidationException::withMessages(['offering_id' => 'This course already has a paper on the timetable.']);
        }
        $paper = $this->timetable->schedule($offering, ExamVenue::findOrFail($data['venue_id']), CarbonImmutable::parse($data['starts_at']), CarbonImmutable::parse($data['ends_at']), $data['notes'] ?? null);

        return response()->json(['data' => $this->paper($paper->load(['offering.course', 'venue', 'invigilators']))], 201);
    }

    public function update(Request $request, ExamPaper $paper): JsonResponse
    {
        Gate::authorize('exams.manage');
        $data = $this->validated($request, false);
        $paper->load(['offering.semester', 'invigilators']);
        $this->timetable->schedule($paper->offering, ExamVenue::findOrFail($data['venue_id'] ?? $paper->exam_venue_id),
            CarbonImmutable::parse($data['starts_at'] ?? $paper->starts_at), CarbonImmutable::parse($data['ends_at'] ?? $paper->ends_at), $data['notes'] ?? $paper->notes, $paper);

        return response()->json(['data' => $this->paper($paper->refresh()->load(['offering.course', 'venue', 'invigilators.staff.person']))]);
    }

    public function destroy(ExamPaper $paper): Response
    {
        Gate::authorize('exams.manage');
        if ($paper->status !== 'draft') {
            throw ValidationException::withMessages(['paper' => 'A published paper is rescheduled, not removed.']);
        }
        $paper->delete();

        return response()->noContent();
    }

    public function addInvigilator(Request $request, ExamPaper $paper): JsonResponse
    {
        Gate::authorize('exams.manage');
        $data = $request->validate(['staff_id' => ['required', 'string', 'exists:staff,uuid'], 'role' => ['sometimes', Rule::in(['chief', 'invigilator'])]]);
        $this->timetable->addInvigilator($paper, Staff::where('uuid', $data['staff_id'])->firstOrFail(), $data['role'] ?? 'invigilator');

        return response()->json(['data' => $this->paper($paper->refresh()->load(['offering.course', 'venue', 'invigilators.staff.person']))]);
    }

    public function removeInvigilator(ExamPaper $paper, int $invigilator): Response
    {
        Gate::authorize('exams.manage');
        ExamInvigilator::where('exam_paper_id', $paper->id)->findOrFail($invigilator)->delete();

        return response()->noContent();
    }

    public function publish(Semester $semester): JsonResponse
    {
        Gate::authorize('exams.manage');

        return response()->json(['data' => ['published' => ExamPaper::where('semester_id', $semester->id)->where('status', 'draft')->update(['status' => 'published', 'updated_at' => now()])]]);
    }

    /** Printable attendance list: the students registered on the course (exam eligibility). */
    public function attendance(ExamPaper $paper, RegistrationService $registrations): JsonResponse
    {
        Gate::any(['exams.view', 'exams.manage']) || abort(403);
        $paper->load(['offering.course', 'venue']);
        $students = $registrations->registeredOn($paper->course_offering_id)->map(fn ($i) => $i->registration->student)->sortBy('matric_no')->values();

        return response()->json(['data' => $this->paper($paper) + ['students' => $students->map(fn ($s) => ['matric_no' => $s->matric_no, 'name' => $s->person->fullName()])]]);
    }

    /** Published papers the signed-in student sits, and invigilation duties for staff. */
    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();
        $student = Student::where('person_id', $user->person_id ?? 0)->latest('id')->first();
        $papers = collect();
        if ($student) {
            $offerings = CourseRegistrationItem::where('status', 'registered')
                ->whereHas('registration', fn ($q) => $q->where('student_id', $student->id)->where('status', 'approved'))->pluck('course_offering_id');
            $papers = ExamPaper::with(['offering.course', 'venue', 'semester.session'])->where('status', 'published')->whereIn('course_offering_id', $offerings)->orderBy('starts_at')->get();
        }
        $staffIds = Staff::where('person_id', $user->person_id ?? 0)->pluck('id');
        $duties = ExamPaper::with(['offering.course', 'venue'])->where('status', 'published')->whereHas('invigilators', fn ($q) => $q->whereIn('staff_id', $staffIds))->orderBy('starts_at')->get();

        return response()->json(['data' => ['papers' => $papers->map(fn ($p) => $this->paper($p)), 'duties' => $duties->map(fn ($p) => $this->paper($p))]]);
    }

    private function validated(Request $request, bool $creating): array
    {
        return $request->validate([
            'offering_id' => [$creating ? 'required' : 'prohibited', 'string'], 'venue_id' => [$creating ? 'required' : 'sometimes', 'integer'],
            'starts_at' => [$creating ? 'required' : 'sometimes', 'date'], 'ends_at' => [$creating ? 'required' : 'sometimes', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
    }

    private function paper(ExamPaper $p): array
    {
        return [
            'id' => $p->uuid, 'status' => $p->status, 'offering_id' => $p->offering->uuid, 'code' => $p->offering->course->code, 'title' => $p->offering->course->title,
            'starts_at' => $p->starts_at->toIso8601String(), 'ends_at' => $p->ends_at->toIso8601String(), 'notes' => $p->notes,
            'venue' => ['id' => $p->venue->id, 'name' => $p->venue->name, 'capacity' => $p->venue->capacity],
            'invigilators' => $p->relationLoaded('invigilators') ? $p->invigilators->map(fn ($i) => ['id' => $i->id, 'role' => $i->role, 'name' => $i->staff?->person?->fullName(), 'staff_no' => $i->staff?->staff_no])->values() : [],
        ];
    }
}
