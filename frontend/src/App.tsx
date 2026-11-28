import { Navigate, Route, Routes } from 'react-router-dom'
import { useAuth } from './app/auth'
import { Spinner } from './design-system'
import { AppShell } from './layout/AppShell'
import { AcademicConfigPage } from './modules/academic/AcademicConfigPage'
import { CourseDetailPage } from './modules/academic/CourseDetailPage'
import { CoursesPage } from './modules/academic/CoursesPage'
import { CurriculumPage } from './modules/academic/CurriculumPage'
import { OfferingDetailPage } from './modules/academic/OfferingDetailPage'
import { OfferingsPage } from './modules/academic/OfferingsPage'
import { ProgrammeDetailPage } from './modules/academic/ProgrammeDetailPage'
import { ProgrammesPage } from './modules/academic/ProgrammesPage'
import { AdmissionConfigPage } from './modules/admissions/AdmissionConfigPage'
import { AdmissionListDetailPage, AdmissionListsPage } from './modules/admissions/AdmissionListsPage'
import { ApplicantHomePage } from './modules/admissions/ApplicantHomePage'
import { ApplicationPage } from './modules/admissions/ApplicationPage'
import { ApplicationReviewPage } from './modules/admissions/ApplicationReviewPage'
import { ApplicationsPage } from './modules/admissions/ApplicationsPage'
import { ClearancePage } from './modules/admissions/ClearancePage'
import { ExerciseDetailPage } from './modules/admissions/ExerciseDetailPage'
import { ExercisesPage } from './modules/admissions/ExercisesPage'
import { OffersPage } from './modules/admissions/OffersPage'
import { RegisterPage } from './modules/admissions/RegisterPage'
import { FeeConfigPage } from './modules/finance/FeeConfigPage'
import { FeeScheduleDetailPage } from './modules/finance/FeeScheduleDetailPage'
import { FeeSchedulesPage } from './modules/finance/FeeSchedulesPage'
import { FinanceDashboardPage } from './modules/finance/FinanceDashboardPage'
import { InvoiceDetailPage } from './modules/finance/InvoiceDetailPage'
import { InvoicesPage } from './modules/finance/InvoicesPage'
import { MyFeesPage, MyInvoicePage, PaymentReturnPage } from './modules/finance/MyFeesPage'
import { PaymentDetailPage, PaymentsPage, VerificationPage } from './modules/finance/PaymentsPage'
import { ReceiptPage } from './modules/finance/ReceiptPage'
import { ReconciliationPage } from './modules/finance/ReconciliationPage'
import { RefundsPage } from './modules/finance/RefundsPage'
import { MoodlePage } from './modules/integrations/MoodlePage'
import { MyCoursesPage, RegistrationFormPage } from './modules/registration/MyCoursesPage'
import { RegistrationDetailPage, RegistrationPoliciesPage, RegistrationsPage } from './modules/registration/RegistrationsPage'
import { AuditLogPage } from './modules/audit/AuditLogPage'
import { LoginPage } from './modules/auth/LoginPage'
import { DashboardPage } from './modules/dashboard/DashboardPage'
import { NotificationsPage } from './modules/dashboard/NotificationsPage'
import { PersonsPage } from './modules/identity/PersonsPage'
import { RolesPage } from './modules/identity/RolesPage'
import { UserDetailPage } from './modules/identity/UserDetailPage'
import { UsersPage } from './modules/identity/UsersPage'
import { CalendarPage } from './modules/institution/CalendarPage'
import { SessionsPage } from './modules/institution/SessionsPage'
import { StructurePage } from './modules/institution/StructurePage'
import { StudentDetailPage } from './modules/registry/StudentDetailPage'
import { StudentsPage } from './modules/registry/StudentsPage'
import { BrandingPage } from './modules/settings/BrandingPage'
import { StaffDetailPage, StaffEventsPage } from './modules/staff/StaffDetailPage'
import { StaffPage } from './modules/staff/StaffPage'
import { AttendancePage, ExamsPage, MyExamsPage } from './modules/exams/ExamsPage'
import { MyResultsPage, StudentAcademicRecordPage } from './modules/results/AcademicRecordPage'
import { ResultsConfigPage } from './modules/results/ResultsConfigPage'
import { AmendmentsPage, ResultSheetDetailPage, ResultSheetsPage, ScoreSheetPage, TeachingPage } from './modules/results/ResultsPages'
import { AwardsPage, CandidateDetailPage, CandidatesPage, ClearanceQueuePage, GraduationListDetailPage, GraduationListsPage } from './modules/graduation/GraduationPages'
import { GraduationConfigPage } from './modules/graduation/GraduationConfigPage'
import { MyGraduationPage, TranscriptPage, VerifyTranscriptPage } from './modules/graduation/TranscriptPages'
import { AlumniPage, AlumnusPage, MyAlumniPage } from './modules/alumni/AlumniPages'
import { InstitutionDashboardPage, ReportPage, ReportsPage, SystemHealthPage } from './modules/reporting/ReportingPages'
import { ApprovalDetailPage } from './modules/workflow/ApprovalDetailPage'
import { ApprovalsPage } from './modules/workflow/ApprovalsPage'

function RequireAuth({ children }: { children: React.ReactNode }) {
  const { user, loading } = useAuth()
  if (loading) return <div className="flex h-full items-center justify-center"><Spinner /></div>
  return user ? <>{children}</> : <Navigate to="/login" replace />
}

/** Portal accounts land on their own pages instead of the staff dashboard: students on fees, applicants on applications. */
function Home() {
  const { portalOnly, portalRoles } = useAuth()
  if (!portalOnly) return <DashboardPage />
  return <Navigate to={portalRoles.includes('student') ? '/fees' : portalRoles.includes('alumnus') ? '/my-alumni' : '/applicant'} replace />
}

export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route path="/register" element={<RegisterPage />} />
      <Route path="/verify" element={<VerifyTranscriptPage />} />
      <Route path="/verify/:code" element={<VerifyTranscriptPage />} />
      <Route element={<RequireAuth><AppShell /></RequireAuth>}>
        <Route index element={<Home />} />
        <Route path="applicant" element={<ApplicantHomePage />} />
        <Route path="applicant/applications/:id" element={<ApplicationPage />} />
        <Route path="admissions/exercises" element={<ExercisesPage />} />
        <Route path="admissions/exercises/:id" element={<ExerciseDetailPage />} />
        <Route path="admissions/applications" element={<ApplicationsPage />} />
        <Route path="admissions/applications/:id" element={<ApplicationReviewPage />} />
        <Route path="admissions/lists" element={<AdmissionListsPage />} />
        <Route path="admissions/lists/:id" element={<AdmissionListDetailPage />} />
        <Route path="admissions/payments" element={<Navigate to="/finance/verification" replace />} />
        <Route path="admissions/offers" element={<OffersPage />} />
        <Route path="admissions/clearance" element={<ClearancePage />} />
        <Route path="admissions/config" element={<AdmissionConfigPage />} />
        <Route path="fees" element={<MyFeesPage />} />
        <Route path="fees/invoices/:id" element={<MyInvoicePage />} />
        <Route path="payments/return" element={<PaymentReturnPage />} />
        <Route path="receipts/:id" element={<ReceiptPage />} />
        <Route path="finance" element={<FinanceDashboardPage />} />
        <Route path="finance/schedules" element={<FeeSchedulesPage />} />
        <Route path="finance/schedules/:id" element={<FeeScheduleDetailPage />} />
        <Route path="finance/invoices" element={<InvoicesPage />} />
        <Route path="finance/invoices/:id" element={<InvoiceDetailPage />} />
        <Route path="finance/payments" element={<PaymentsPage />} />
        <Route path="finance/payments/:id" element={<PaymentDetailPage />} />
        <Route path="finance/verification" element={<VerificationPage />} />
        <Route path="finance/refunds" element={<RefundsPage />} />
        <Route path="finance/reconciliation" element={<ReconciliationPage />} />
        <Route path="finance/config" element={<FeeConfigPage />} />
        <Route path="my-courses" element={<MyCoursesPage />} />
        <Route path="registration/form/:id" element={<RegistrationFormPage />} />
        <Route path="registrations" element={<RegistrationsPage />} />
        <Route path="registrations/:id" element={<RegistrationDetailPage />} />
        <Route path="registration-policies" element={<RegistrationPoliciesPage />} />
        <Route path="integrations/moodle" element={<MoodlePage />} />
        <Route path="students" element={<StudentsPage />} />
        <Route path="students/:id" element={<StudentDetailPage />} />
        <Route path="approvals" element={<ApprovalsPage />} />
        <Route path="approvals/:id" element={<ApprovalDetailPage />} />
        <Route path="calendar" element={<CalendarPage />} />
        <Route path="structure" element={<StructurePage />} />
        <Route path="sessions" element={<SessionsPage />} />
        <Route path="academic/programmes" element={<ProgrammesPage />} />
        <Route path="academic/programmes/:id" element={<ProgrammeDetailPage />} />
        <Route path="academic/courses" element={<CoursesPage />} />
        <Route path="academic/courses/:id" element={<CourseDetailPage />} />
        <Route path="academic/curricula/:id" element={<CurriculumPage />} />
        <Route path="academic/offerings" element={<OfferingsPage />} />
        <Route path="academic/offerings/:id" element={<OfferingDetailPage />} />
        <Route path="academic/config" element={<AcademicConfigPage />} />
        <Route path="persons" element={<PersonsPage />} />
        <Route path="staff" element={<StaffPage />} />
        <Route path="staff/:id" element={<StaffDetailPage />} />
        <Route path="hr/events" element={<StaffEventsPage />} />
        <Route path="teaching" element={<TeachingPage />} />
        <Route path="teaching/:offering" element={<ScoreSheetPage />} />
        <Route path="results" element={<ResultSheetsPage />} />
        <Route path="results/sheets/:id" element={<ResultSheetDetailPage />} />
        <Route path="results/amendments" element={<AmendmentsPage />} />
        <Route path="results/config" element={<ResultsConfigPage />} />
        <Route path="students/:id/academic-record" element={<StudentAcademicRecordPage />} />
        <Route path="my-results" element={<MyResultsPage />} />
        <Route path="my-exams" element={<MyExamsPage />} />
        <Route path="exams" element={<ExamsPage />} />
        <Route path="exams/:id/attendance" element={<AttendancePage />} />
        <Route path="graduation" element={<CandidatesPage />} />
        <Route path="graduation/candidates/:id" element={<CandidateDetailPage />} />
        <Route path="graduation/clearance" element={<ClearanceQueuePage />} />
        <Route path="graduation/lists" element={<GraduationListsPage />} />
        <Route path="graduation/lists/:id" element={<GraduationListDetailPage />} />
        <Route path="graduation/awards" element={<AwardsPage />} />
        <Route path="graduation/config" element={<GraduationConfigPage />} />
        <Route path="transcripts/:id" element={<TranscriptPage />} />
        <Route path="my-graduation" element={<MyGraduationPage />} />
        <Route path="alumni" element={<AlumniPage />} />
        <Route path="alumni/:id" element={<AlumnusPage />} />
        <Route path="my-alumni" element={<MyAlumniPage />} />
        <Route path="insights" element={<InstitutionDashboardPage />} />
        <Route path="reports" element={<ReportsPage />} />
        <Route path="reports/:key" element={<ReportPage />} />
        <Route path="system/health" element={<SystemHealthPage />} />
        <Route path="users" element={<UsersPage />} />
        <Route path="users/:id" element={<UserDetailPage />} />
        <Route path="roles" element={<RolesPage />} />
        <Route path="audit" element={<AuditLogPage />} />
        <Route path="notifications" element={<NotificationsPage />} />
        <Route path="settings/branding" element={<BrandingPage />} />
        <Route path="*" element={<p className="text-sm text-muted">Page not found.</p>} />
      </Route>
    </Routes>
  )
}
