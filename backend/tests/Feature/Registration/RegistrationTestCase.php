<?php

namespace Tests\Feature\Registration;

use App\Modules\Curriculum\Models\Course;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Identity\Models\User;
use App\Modules\Institution\Models\Semester;
use App\Modules\Offerings\Models\CourseOffering;
use App\Modules\Registration\Models\RegistrationPolicy;
use App\Modules\Registry\Models\Student;
use Database\Seeders\RegistrationSetupSeeder;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Finance\FinanceTestCase;

abstract class RegistrationTestCase extends FinanceTestCase
{
    protected Semester $first;

    protected CurriculumVersion $curriculumV1;

    /** @var array<string, Course> */
    protected array $courses = [];

    /** @var array<string, CourseOffering> */
    protected array $offerings = [];

    protected User $adviser;

    protected User $hod;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RegistrationSetupSeeder::class);
        RegistrationPolicy::query()->update(['fee_requirement' => 'none']);
        $this->session2026->update(['course_registration_status' => 'open', 'is_current' => true]);
        $this->first = $this->semester($this->session2026, 1);
        $this->first->update(['registration_opens_on' => today()->subWeek(), 'registration_closes_on' => today()->addWeek(),
            'add_drop_opens_on' => today()->subDay(), 'add_drop_closes_on' => today()->addWeeks(2), 'status' => 'active']);

        $csc = $this->units['csc'];
        foreach ([['CSC 101', 3, 'core'], ['MTS 101', 3, 'core'], ['GST 101', 2, 'general_studies'], ['CSC 103', 2, 'elective'], ['CSC 105', 2, 'elective'], ['CSC 107', 2, 'elective']] as [$code, $units]) {
            $this->courses[$code] = $this->course($csc, $code, $units, 100, 1);
        }
        $this->courses['CSC 001'] = $this->course($csc, 'CSC 001', 1, 100, 2);
        $this->courses['CSC 002'] = $this->course($csc, 'CSC 002', 2, 100, 2);
        $this->courses['CSC 002']->requisites()->create(['required_course_id' => $this->courses['CSC 101']->id, 'type' => 'prerequisite']);
        $this->courses['CSC 107']->requisites()->create(['required_course_id' => $this->courses['CSC 001']->id, 'type' => 'prerequisite']);

        $this->curriculumV1 = CurriculumVersion::create([
            'programme_id' => $this->csc->id, 'version' => 1, 'title' => 'B.Sc. CSC v1', 'effective_session_id' => $this->session2026->id,
            'duration_years' => 4, 'required_credit_units' => 120, 'min_semester_units' => 6, 'max_semester_units' => 10, 'status' => 'draft',
        ]);
        foreach ([['CSC 101', 'core'], ['MTS 101', 'core'], ['GST 101', 'general_studies'], ['CSC 103', 'elective'], ['CSC 105', 'elective'], ['CSC 107', 'elective'], ['CSC 001', 'core'], ['CSC 002', 'core']] as [$code, $category]) {
            $c = $this->courses[$code];
            $this->curriculumV1->courses()->create(['course_id' => $c->id, 'level' => 100, 'semester_sequence' => $c->semester_sequence, 'category' => $category, 'credit_units' => $c->credit_units]);
        }
        $this->curriculumV1->forceFill(['status' => 'published'])->save();

        foreach ($this->courses as $code => $course) {
            if ($course->semester_sequence === 1) {
                $this->offerings[$code] = CourseOffering::create([
                    'course_id' => $course->id, 'semester_id' => $this->first->id, 'group_code' => 'A', 'org_unit_id' => $csc->id,
                    'status' => 'published', 'lms_shortname' => str_replace(' ', '', $code).'-2026-1', 'published_at' => now(),
                ]);
            }
        }
        $this->adviser = $this->userWith(['registration.view', 'registration.advise', 'students.view'], $csc);
        $this->hod = $this->userWith(['registration.view', 'registration.approve'], $csc);
    }

    protected function registrant(): Student
    {
        $student = $this->student();
        $student->update(['curriculum_version_id' => $this->curriculumV1->id]);

        return $student;
    }

    /** @param list<string> $codes */
    protected function choose(Student $student, array $codes): TestResponse
    {
        return $this->actingAs($this->userOf($student))->putJson("/api/v1/my/registration/{$this->first->id}/courses", [
            'offerings' => array_map(fn ($c) => $this->offerings[$c]->uuid, $codes),
        ]);
    }

    protected function approveAll(string $workflow): void
    {
        $this->actingAs($this->adviser)->postJson("/api/v1/workflows/{$workflow}/actions", ['action' => 'approve'])->assertOk();
        $this->actingAs($this->hod)->postJson("/api/v1/workflows/{$workflow}/actions", ['action' => 'approve'])->assertOk();
    }
}
