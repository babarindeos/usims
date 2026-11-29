import { lazy, Suspense } from 'react'
import { Navigate, Route, Routes } from 'react-router-dom'
import { useAuth } from './app/auth'
import { Spinner } from './design-system'
import { AppShell } from './layout/AppShell'
import { LoginPage } from './modules/auth/LoginPage'
import { DashboardPage } from './modules/dashboard/DashboardPage'

// Pages load on first visit so the first screen downloads only what it needs.
const ApprovalChainsPage = lazy(() => import('./modules/workflow/ApprovalChainsPage').then(m => ({ default: m.ApprovalChainsPage })))
const NotificationTemplatesPage = lazy(() => import('./modules/settings/NotificationTemplatesPage').then(m => ({ default: m.NotificationTemplatesPage })))
const ForgotPasswordPage = lazy(() => import('./modules/auth/PasswordResetPages').then(m => ({ default: m.ForgotPasswordPage })))
const ResetPasswordPage = lazy(() => import('./modules/auth/PasswordResetPages').then(m => ({ default: m.ResetPasswordPage })))
const AcademicConfigPage = lazy(() => import('./modules/academic/AcademicConfigPage').then(m => ({ default: m.AcademicConfigPage })))
const CourseDetailPage = lazy(() => import('./modules/academic/CourseDetailPage').then(m => ({ default: m.CourseDetailPage })))
const CoursesPage = lazy(() => import('./modules/academic/CoursesPage').then(m => ({ default: m.CoursesPage })))
const CurriculumPage = lazy(() => import('./modules/academic/CurriculumPage').then(m => ({ default: m.CurriculumPage })))
const OfferingDetailPage = lazy(() => import('./modules/academic/OfferingDetailPage').then(m => ({ default: m.OfferingDetailPage })))
const OfferingsPage = lazy(() => import('./modules/academic/OfferingsPage').then(m => ({ default: m.OfferingsPage })))
const ProgrammeDetailPage = lazy(() => import('./modules/academic/ProgrammeDetailPage').then(m => ({ default: m.ProgrammeDetailPage })))
const ProgrammesPage = lazy(() => import('./modules/academic/ProgrammesPage').then(m => ({ default: m.ProgrammesPage })))
const AdmissionConfigPage = lazy(() => import('./modules/admissions/AdmissionConfigPage').then(m => ({ default: m.AdmissionConfigPage })))
const AdmissionListDetailPage = lazy(() => import('./modules/admissions/AdmissionListsPage').then(m => ({ default: m.AdmissionListDetailPage })))
const AdmissionListsPage = lazy(() => import('./modules/admissions/AdmissionListsPage').then(m => ({ default: m.AdmissionListsPage })))
const ApplicantHomePage = lazy(() => import('./modules/admissions/ApplicantHomePage').then(m => ({ default: m.ApplicantHomePage })))
const ApplicationPage = lazy(() => import('./modules/admissions/ApplicationPage').then(m => ({ default: m.ApplicationPage })))
const ApplicationReviewPage = lazy(() => import('./modules/admissions/ApplicationReviewPage').then(m => ({ default: m.ApplicationReviewPage })))
const ApplicationsPage = lazy(() => import('./modules/admissions/ApplicationsPage').then(m => ({ default: m.ApplicationsPage })))
const ClearancePage = lazy(() => import('./modules/admissions/ClearancePage').then(m => ({ default: m.ClearancePage })))
const ExerciseDetailPage = lazy(() => import('./modules/admissions/ExerciseDetailPage').then(m => ({ default: m.ExerciseDetailPage })))
const ExercisesPage = lazy(() => import('./modules/admissions/ExercisesPage').then(m => ({ default: m.ExercisesPage })))
const OffersPage = lazy(() => import('./modules/admissions/OffersPage').then(m => ({ default: m.OffersPage })))
const RegisterPage = lazy(() => import('./modules/admissions/RegisterPage').then(m => ({ default: m.RegisterPage })))
const FeeConfigPage = lazy(() => import('./modules/finance/FeeConfigPage').then(m => ({ default: m.FeeConfigPage })))
const FeeScheduleDetailPage = lazy(() => import('./modules/finance/FeeScheduleDetailPage').then(m => ({ default: m.FeeScheduleDetailPage })))
const FeeSchedulesPage = lazy(() => import('./modules/finance/FeeSchedulesPage').then(m => ({ default: m.FeeSchedulesPage })))
const FinanceDashboardPage = lazy(() => import('./modules/finance/FinanceDashboardPage').then(m => ({ default: m.FinanceDashboardPage })))
const InvoiceDetailPage = lazy(() => import('./modules/finance/InvoiceDetailPage').then(m => ({ default: m.InvoiceDetailPage })))
const InvoicesPage = lazy(() => import('./modules/finance/InvoicesPage').then(m => ({ default: m.InvoicesPage })))
const MyFeesPage = lazy(() => import('./modules/finance/MyFeesPage').then(m => ({ default: m.MyFeesPage })))
const MyInvoicePage = lazy(() => import('./modules/finance/MyFeesPage').then(m => ({ default: m.MyInvoicePage })))
const PaymentReturnPage = lazy(() => import('./modules/finance/MyFeesPage').then(m => ({ default: m.PaymentReturnPage })))
const PaymentDetailPage = lazy(() => import('./modules/finance/PaymentsPage').then(m => ({ default: m.PaymentDetailPage })))
const PaymentsPage = lazy(() => import('./modules/finance/PaymentsPage').then(m => ({ default: m.PaymentsPage })))
const VerificationPage = lazy(() => import('./modules/finance/PaymentsPage').then(m => ({ default: m.VerificationPage })))
const ReceiptPage = lazy(() => import('./modules/finance/ReceiptPage').then(m => ({ default: m.ReceiptPage })))
const ReconciliationPage = lazy(() => import('./modules/finance/ReconciliationPage').then(m => ({ default: m.ReconciliationPage })))
const RefundsPage = lazy(() => import('./modules/finance/RefundsPage').then(m => ({ default: m.RefundsPage })))
const MoodlePage = lazy(() => import('./modules/integrations/MoodlePage').then(m => ({ default: m.MoodlePage })))
const MyCoursesPage = lazy(() => import('./modules/registration/MyCoursesPage').then(m => ({ default: m.MyCoursesPage })))
const RegistrationFormPage = lazy(() => import('./modules/registration/MyCoursesPage').then(m => ({ default: m.RegistrationFormPage })))
const RegistrationDetailPage = lazy(() => import('./modules/registration/RegistrationsPage').then(m => ({ default: m.RegistrationDetailPage })))
const RegistrationPoliciesPage = lazy(() => import('./modules/registration/RegistrationsPage').then(m => ({ default: m.RegistrationPoliciesPage })))
const RegistrationsPage = lazy(() => import('./modules/registration/RegistrationsPage').then(m => ({ default: m.RegistrationsPage })))
const AuditLogPage = lazy(() => import('./modules/audit/AuditLogPage').then(m => ({ default: m.AuditLogPage })))
const NotificationsPage = lazy(() => import('./modules/dashboard/NotificationsPage').then(m => ({ default: m.NotificationsPage })))
const PersonsPage = lazy(() => import('./modules/identity/PersonsPage').then(m => ({ default: m.PersonsPage })))
const RolesPage = lazy(() => import('./modules/identity/RolesPage').then(m => ({ default: m.RolesPage })))
const UserDetailPage = lazy(() => import('./modules/identity/UserDetailPage').then(m => ({ default: m.UserDetailPage })))
const UsersPage = lazy(() => import('./modules/identity/UsersPage').then(m => ({ default: m.UsersPage })))
const CalendarPage = lazy(() => import('./modules/institution/CalendarPage').then(m => ({ default: m.CalendarPage })))
const SessionsPage = lazy(() => import('./modules/institution/SessionsPage').then(m => ({ default: m.SessionsPage })))
const StructurePage = lazy(() => import('./modules/institution/StructurePage').then(m => ({ default: m.StructurePage })))
const StudentDetailPage = lazy(() => import('./modules/registry/StudentDetailPage').then(m => ({ default: m.StudentDetailPage })))
const StudentsPage = lazy(() => import('./modules/registry/StudentsPage').then(m => ({ default: m.StudentsPage })))
const BrandingPage = lazy(() => import('./modules/settings/BrandingPage').then(m => ({ default: m.BrandingPage })))
const StaffDetailPage = lazy(() => import('./modules/staff/StaffDetailPage').then(m => ({ default: m.StaffDetailPage })))
const StaffEventsPage = lazy(() => import('./modules/staff/StaffDetailPage').then(m => ({ default: m.StaffEventsPage })))
const StaffPage = lazy(() => import('./modules/staff/StaffPage').then(m => ({ default: m.StaffPage })))
const AttendancePage = lazy(() => import('./modules/exams/ExamsPage').then(m => ({ default: m.AttendancePage })))
const ExamsPage = lazy(() => import('./modules/exams/ExamsPage').then(m => ({ default: m.ExamsPage })))
const MyExamsPage = lazy(() => import('./modules/exams/ExamsPage').then(m => ({ default: m.MyExamsPage })))
const MyResultsPage = lazy(() => import('./modules/results/AcademicRecordPage').then(m => ({ default: m.MyResultsPage })))
const StudentAcademicRecordPage = lazy(() => import('./modules/results/AcademicRecordPage').then(m => ({ default: m.StudentAcademicRecordPage })))
const ResultsConfigPage = lazy(() => import('./modules/results/ResultsConfigPage').then(m => ({ default: m.ResultsConfigPage })))
const AmendmentsPage = lazy(() => import('./modules/results/ResultsPages').then(m => ({ default: m.AmendmentsPage })))
const ResultSheetDetailPage = lazy(() => import('./modules/results/ResultsPages').then(m => ({ default: m.ResultSheetDetailPage })))
const ResultSheetsPage = lazy(() => import('./modules/results/ResultsPages').then(m => ({ default: m.ResultSheetsPage })))
const ScoreSheetPage = lazy(() => import('./modules/results/ResultsPages').then(m => ({ default: m.ScoreSheetPage })))
const TeachingPage = lazy(() => import('./modules/results/ResultsPages').then(m => ({ default: m.TeachingPage })))
const AwardsPage = lazy(() => import('./modules/graduation/GraduationPages').then(m => ({ default: m.AwardsPage })))
const CandidateDetailPage = lazy(() => import('./modules/graduation/GraduationPages').then(m => ({ default: m.CandidateDetailPage })))
const CandidatesPage = lazy(() => import('./modules/graduation/GraduationPages').then(m => ({ default: m.CandidatesPage })))
const ClearanceQueuePage = lazy(() => import('./modules/graduation/GraduationPages').then(m => ({ default: m.ClearanceQueuePage })))
const GraduationListDetailPage = lazy(() => import('./modules/graduation/GraduationPages').then(m => ({ default: m.GraduationListDetailPage })))
const GraduationListsPage = lazy(() => import('./modules/graduation/GraduationPages').then(m => ({ default: m.GraduationListsPage })))
const GraduationConfigPage = lazy(() => import('./modules/graduation/GraduationConfigPage').then(m => ({ default: m.GraduationConfigPage })))
const MyGraduationPage = lazy(() => import('./modules/graduation/TranscriptPages').then(m => ({ default: m.MyGraduationPage })))
const TranscriptPage = lazy(() => import('./modules/graduation/TranscriptPages').then(m => ({ default: m.TranscriptPage })))
const VerifyTranscriptPage = lazy(() => import('./modules/graduation/TranscriptPages').then(m => ({ default: m.VerifyTranscriptPage })))
const AlumniPage = lazy(() => import('./modules/alumni/AlumniPages').then(m => ({ default: m.AlumniPage })))
const AlumnusPage = lazy(() => import('./modules/alumni/AlumniPages').then(m => ({ default: m.AlumnusPage })))
const MyAlumniPage = lazy(() => import('./modules/alumni/AlumniPages').then(m => ({ default: m.MyAlumniPage })))
const InstitutionDashboardPage = lazy(() => import('./modules/reporting/ReportingPages').then(m => ({ default: m.InstitutionDashboardPage })))
const ReportPage = lazy(() => import('./modules/reporting/ReportingPages').then(m => ({ default: m.ReportPage })))
const ReportsPage = lazy(() => import('./modules/reporting/ReportingPages').then(m => ({ default: m.ReportsPage })))
const SystemHealthPage = lazy(() => import('./modules/reporting/ReportingPages').then(m => ({ default: m.SystemHealthPage })))
const ApprovalDetailPage = lazy(() => import('./modules/workflow/ApprovalDetailPage').then(m => ({ default: m.ApprovalDetailPage })))
const ApprovalsPage = lazy(() => import('./modules/workflow/ApprovalsPage').then(m => ({ default: m.ApprovalsPage })))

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
    <Suspense fallback={<div className="flex h-full items-center justify-center"><Spinner /></div>}>
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route path="/register" element={<RegisterPage />} />
      <Route path="/forgot-password" element={<ForgotPasswordPage />} />
      <Route path="/reset-password" element={<ResetPasswordPage />} />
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
        <Route path="settings/messages" element={<NotificationTemplatesPage />} />
        <Route path="settings/approvals" element={<ApprovalChainsPage />} />
        <Route path="settings/branding" element={<BrandingPage />} />
        <Route path="*" element={<p className="text-sm text-muted">Page not found.</p>} />
      </Route>
    </Routes>
    </Suspense>
  )
}
