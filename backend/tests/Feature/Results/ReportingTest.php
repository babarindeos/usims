<?php

namespace Tests\Feature\Results;

use App\Modules\Audit\Models\AuditLog;

class ReportingTest extends ResultsTestCase
{
    public function test_dashboards_and_reports_respect_scope_and_permissions(): void
    {
        $ada = $this->registeredStudent(['CSC 101', 'MTS 101']);
        $this->publishCsc101([$ada->uuid => ['TEST' => 18, 'ASSIGNMENT' => 9, 'EXAM' => 50]]);
        $this->session2026->update(['is_current' => true]);

        $vc = $this->userWith(['reports.view', 'reports.export', 'students.view', 'results.view', 'registration.view']);
        $overview = $this->actingAs($vc)->getJson('/api/v1/dashboard/overview')->assertOk()->json('data');
        $this->assertSame('University-wide', $overview['scope']);
        $this->assertSame(1, $overview['students']['total']);
        $this->assertSame([['label' => 'Computer Science', 'count' => 1]], array_map(fn ($r) => ['label' => str_contains($r['label'], 'Computer') ? 'Computer Science' : $r['label'], 'count' => $r['count']], $overview['students']['by_department']));
        $this->assertEquals(5.0, $overview['results']['mean_gpa']);
        $this->assertEquals(100, $overview['results']['pass_rate']);
        $this->assertArrayNotHasKey('finance', $overview, 'no finance figures without finance.reports');
        $this->assertArrayNotHasKey('staff', $overview);

        // A department-scoped user sees only their department.
        $mtsHead = $this->userWith(['reports.view', 'students.view'], $this->units['mts']);
        $this->assertSame(0, $this->actingAs($mtsHead)->getJson('/api/v1/dashboard/overview')->json('data.students.total'));
        $this->assertSame(0, $this->getJson('/api/v1/reports/students')->assertOk()->json('meta.total'));

        $reports = collect($this->actingAs($vc)->getJson('/api/v1/reports')->assertOk()->json('data'))->pluck('key');
        $this->assertTrue($reports->contains('course-results'));
        $this->assertFalse($reports->contains('invoices'));
        $this->getJson('/api/v1/reports/invoices')->assertForbidden();

        $this->getJson('/api/v1/reports/students?q='.urlencode($ada->matric_no))->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.matric_no', $ada->matric_no);
        $this->getJson('/api/v1/reports/course-results')->assertOk()->assertJsonPath('data.0.passed', 1);
        $csv = $this->get('/api/v1/reports/students?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Matric no",Name,Programme', $csv);
        $this->assertStringContainsString($ada->matric_no, $csv);
        $xlsx = $this->get('/api/v1/reports/registrations?format=xlsx')->assertOk()->streamedContent();
        $this->assertStringStartsWith('PK', $xlsx);
        $this->assertSame(2, AuditLog::where('action', 'exported')->count());

        $this->actingAs($mtsHead)->get('/api/v1/reports/students?format=csv')->assertForbidden();
        $this->actingAs($this->userWith(['students.view']))->getJson('/api/v1/dashboard/overview')->assertForbidden();
    }
}
