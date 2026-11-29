<?php

namespace App\Modules\Core\Providers;

use App\Modules\Admissions\Events\ApplicationSubmitted;
use App\Modules\Admissions\Events\ClearanceCompleted;
use App\Modules\Admissions\Listeners\AdmissionWorkflowListener;
use App\Modules\Admissions\Listeners\ScreenOnSubmission;
use App\Modules\Admissions\Listeners\SyncAdmissionPayment;
use App\Modules\Alumni\Listeners\CreateAlumnusOnAward;
use App\Modules\Audit\Services\AuditContext;
use App\Modules\Curriculum\Listeners\SyncCurriculumWithWorkflow;
use App\Modules\Finance\Events\BankPaymentRejected;
use App\Modules\Finance\Events\InvoiceSettled;
use App\Modules\Finance\Events\PaymentSucceeded;
use App\Modules\Finance\Listeners\FinanceWorkflowListener;
use App\Modules\Finance\Listeners\NotifyPaymentReceived;
use App\Modules\Graduation\Events\DegreeAwarded;
use App\Modules\Graduation\Listeners\GraduationWorkflowListener;
use App\Modules\Graduation\Listeners\NotifyGraduate;
use App\Modules\Identity\Listeners\RevokeAccessOnStaffExit;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Lms\Listeners\QueueMoodleSync;
use App\Modules\Offerings\Events\OfferingPublished;
use App\Modules\Offerings\Events\StaffAssigned;
use App\Modules\Offerings\Events\StaffAssignmentEnded;
use App\Modules\Offerings\Listeners\FlagAssignmentsOnStaffChange;
use App\Modules\Registration\Events\CourseRegistrationApproved;
use App\Modules\Registration\Events\RegistrationChanged;
use App\Modules\Registration\Listeners\RegistrationWorkflowListener;
use App\Modules\Registry\Events\StudentMatriculated;
use App\Modules\Registry\Events\StudentStatusChanged;
use App\Modules\Registry\Listeners\ActivateOnRegistration;
use App\Modules\Registry\Listeners\GrantStudentAccess;
use App\Modules\Registry\Listeners\MatriculateWhenCleared;
use App\Modules\Results\Events\ResultAmended;
use App\Modules\Results\Events\ResultsPublished;
use App\Modules\Results\Listeners\NotifyResultsPublished;
use App\Modules\Results\Listeners\ResultsWorkflowListener;
use App\Modules\Staff\Events\StaffStatusChanged;
use App\Modules\Staff\Listeners\StaffWorkflowListener;
use App\Modules\Workflow\Events\WorkflowCompleted;
use App\Modules\Workflow\Events\WorkflowStageChanged;
use App\Modules\Workflow\Listeners\NotifyInitiatorOfOutcome;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Wires every module: migrations, routes, the scoped permission gate and shared services. */
class ModuleServiceProvider extends ServiceProvider
{
    public const MODULES = ['Identity', 'Institution', 'Audit', 'Workflow', 'Notifications', 'Programmes', 'Staff', 'Curriculum', 'Offerings', 'Admissions', 'Registry', 'Finance', 'Registration', 'Lms', 'Results', 'Exams', 'Graduation', 'Alumni', 'Reporting'];

    public function register(): void
    {
        $this->app->scoped(AuditContext::class);
        $this->app->scoped(AccessService::class);
    }

    public function boot(): void
    {
        foreach (self::MODULES as $module) {
            $this->loadMigrationsFrom(app_path("Modules/{$module}/Database/Migrations"));

            $routes = app_path("Modules/{$module}/routes.php");
            if (is_file($routes)) {
                Route::middleware('api')->prefix('api/v1')->group($routes);
            }
        }

        // Abilities shaped like "module.action" are permission codes checked with scope.
        Gate::before(function ($user, string $ability, array $arguments) {
            if (! $user instanceof User || ! str_contains($ability, '.')) {
                return null;
            }

            return app(AccessService::class)->allows($user, $ability, $arguments[0] ?? null);
        });

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(config('usims.limits.login_per_account'))->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(config('usims.limits.login_per_address'))->by($request->ip()),
        ]);
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(config('usims.limits.api_per_user'))->by($request->user()?->id ?: $request->ip()));

        Event::listen(WorkflowCompleted::class, NotifyInitiatorOfOutcome::class);
        Event::listen(WorkflowStageChanged::class, SyncCurriculumWithWorkflow::class);
        Event::listen(StaffStatusChanged::class, FlagAssignmentsOnStaffChange::class);
        Event::listen(WorkflowStageChanged::class, AdmissionWorkflowListener::class);
        Event::listen(ApplicationSubmitted::class, ScreenOnSubmission::class);
        Event::listen(ClearanceCompleted::class, MatriculateWhenCleared::class);
        Event::listen(StudentMatriculated::class, GrantStudentAccess::class);
        Event::listen(WorkflowStageChanged::class, FinanceWorkflowListener::class);
        Event::listen(InvoiceSettled::class, SyncAdmissionPayment::class);
        Event::listen(BankPaymentRejected::class, SyncAdmissionPayment::class);
        Event::listen(PaymentSucceeded::class, NotifyPaymentReceived::class);
        Event::listen(BankPaymentRejected::class, NotifyPaymentReceived::class);
        Event::listen(WorkflowStageChanged::class, RegistrationWorkflowListener::class);
        // Order matters: the student is activated (and provisioned) before enrolments are queued.
        Event::listen(CourseRegistrationApproved::class, ActivateOnRegistration::class);
        Event::listen(WorkflowStageChanged::class, ResultsWorkflowListener::class);
        Event::listen(ResultsPublished::class, NotifyResultsPublished::class);
        Event::listen(ResultAmended::class, NotifyResultsPublished::class);
        Event::listen(WorkflowStageChanged::class, StaffWorkflowListener::class);
        Event::listen(StaffStatusChanged::class, RevokeAccessOnStaffExit::class);
        Event::listen(WorkflowStageChanged::class, GraduationWorkflowListener::class);
        Event::listen(DegreeAwarded::class, CreateAlumnusOnAward::class);
        Event::listen(DegreeAwarded::class, NotifyGraduate::class);
        foreach ([CourseRegistrationApproved::class, RegistrationChanged::class, StudentStatusChanged::class, StaffStatusChanged::class, OfferingPublished::class, StaffAssigned::class, StaffAssignmentEnded::class] as $event) {
            Event::listen($event, QueueMoodleSync::class);
        }
    }
}
