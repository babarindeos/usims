<?php

namespace App\Modules\Exams\Services;

use App\Modules\Exams\Models\ExamPaper;
use App\Modules\Exams\Models\ExamVenue;
use App\Modules\Offerings\Models\CourseOffering;
use App\Modules\Registration\Services\RegistrationService;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Schedules one paper per offering and refuses clashes: the venue is taken, the venue is too small for
 * the registered students, a student sits two papers at once, or an invigilator is in two places.
 */
class ExamTimetable
{
    public function __construct(private RegistrationService $registrations) {}

    public function schedule(CourseOffering $offering, ExamVenue $venue, CarbonImmutable $starts, CarbonImmutable $ends, ?string $notes, ?ExamPaper $paper = null): ExamPaper
    {
        if ($ends->lte($starts)) {
            throw ValidationException::withMessages(['ends_at' => 'The paper must end after it starts.']);
        }
        if (! $venue->active) {
            throw ValidationException::withMessages(['venue_id' => 'This venue is not in use.']);
        }
        $semester = $offering->semester;
        if ($starts->toDateString() < $semester->starts_on->toDateString() || $ends->toDateString() > $semester->ends_on->toDateString()) {
            throw ValidationException::withMessages(['starts_at' => "The paper must fall within {$semester->name} ({$semester->starts_on->toDateString()} to {$semester->ends_on->toDateString()})."]);
        }
        $students = $this->students($offering->id);
        if ($students->count() > $venue->capacity) {
            throw ValidationException::withMessages(['venue_id' => "{$venue->name} seats {$venue->capacity}; {$students->count()} students are registered."]);
        }
        $overlapping = ExamPaper::with(['offering.course', 'venue', 'invigilators'])->where('semester_id', $offering->semester_id)->where('id', '!=', $paper?->id ?? 0)
            ->where('starts_at', '<', $ends)->where('ends_at', '>', $starts)->get();
        if ($taken = $overlapping->firstWhere('exam_venue_id', $venue->id)) {
            throw ValidationException::withMessages(['venue_id' => "{$venue->name} is booked for {$taken->offering->course->code} at that time."]);
        }
        foreach ($overlapping as $other) {
            $both = $students->intersect($this->students($other->course_offering_id))->count();
            if ($both > 0) {
                throw ValidationException::withMessages(['starts_at' => "{$both} student(s) also sit {$other->offering->course->code} at that time."]);
            }
        }
        if ($paper) {
            $this->checkInvigilators($paper->invigilators->pluck('staff_id'), $overlapping);
        }
        $data = ['semester_id' => $offering->semester_id, 'course_offering_id' => $offering->id, 'exam_venue_id' => $venue->id, 'starts_at' => $starts, 'ends_at' => $ends, 'notes' => $notes];
        if ($paper) {
            $paper->update($data);

            return $paper;
        }

        return ExamPaper::create($data + ['status' => 'draft']);
    }

    public function addInvigilator(ExamPaper $paper, Staff $staff, string $role): void
    {
        if (! $staff->isActive()) {
            throw ValidationException::withMessages(['staff_id' => "This staff member is {$staff->employment_status}."]);
        }
        if ($paper->invigilators()->where('staff_id', $staff->id)->exists()) {
            throw ValidationException::withMessages(['staff_id' => 'Already assigned to this paper.']);
        }
        $overlapping = ExamPaper::with(['offering.course', 'invigilators'])->where('id', '!=', $paper->id)
            ->where('starts_at', '<', $paper->ends_at)->where('ends_at', '>', $paper->starts_at)->get();
        $this->checkInvigilators(collect([$staff->id]), $overlapping);
        $paper->invigilators()->create(['staff_id' => $staff->id, 'role' => $role]);
    }

    /** Registered student ids for an offering. */
    public function students(int $offeringId): Collection
    {
        return $this->registrations->registeredOn($offeringId)->map(fn ($i) => $i->registration->student_id)->unique()->values();
    }

    private function checkInvigilators(Collection $staffIds, Collection $overlapping): void
    {
        foreach ($overlapping as $other) {
            if ($other->invigilators->pluck('staff_id')->intersect($staffIds)->isNotEmpty()) {
                throw ValidationException::withMessages(['staff_id' => "An invigilator is already on {$other->offering->course->code} at that time."]);
            }
        }
    }
}
