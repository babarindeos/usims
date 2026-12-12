// Sidebar entries. Each shows when the user holds its permission somewhere; the API still checks scope.
// Applicant-only accounts see the applicant entries; everyone else sees the staff entries.
export type NavItem = { to: string; label: string; permission?: string; section: string; portalRole?: string }

/** Self-service entries for applicant and student accounts, shown by the portal roles held. */
export const PORTAL_NAV: NavItem[] = [
  { to: '/applicant', label: 'My applications', section: 'My portal', portalRole: 'applicant' },
  { to: '/fees', label: 'My fees and payments', section: 'My portal' },
  { to: '/my-courses', label: 'My courses', section: 'My portal', portalRole: 'student' },
  { to: '/my-exams', label: 'My examinations', section: 'My portal', portalRole: 'student' },
  { to: '/my-results', label: 'My results', section: 'My portal', portalRole: 'student' },
  { to: '/my-graduation', label: 'My graduation', section: 'My portal', portalRole: 'student' },
  { to: '/my-alumni', label: 'My alumni record', section: 'My portal', portalRole: 'alumnus' },
  { to: '/notifications', label: 'Notifications', section: 'My portal' },
]

export const NAV: NavItem[] = [
  { to: '/', label: 'Dashboard', section: 'Overview' },
  { to: '/approvals', label: 'Approvals', section: 'Overview' },
  { to: '/calendar', label: 'Academic calendar', section: 'Overview' },

  { to: '/structure', label: 'Organisation structure', section: 'Institution' },
  { to: '/sessions', label: 'Sessions and semesters', section: 'Institution' },

  { to: '/academic/programmes', label: 'Programmes', section: 'Academics' },
  { to: '/academic/courses', label: 'Course catalogue', section: 'Academics' },
  { to: '/academic/offerings', label: 'Course offerings', section: 'Academics' },
  { to: '/academic/config', label: 'Academic configuration', permission: 'academic_config.manage', section: 'Academics' },

  { to: '/admissions/exercises', label: 'Admission exercises', permission: 'admissions.view', section: 'Admissions' },
  { to: '/admissions/applications', label: 'Applications', permission: 'admissions.view', section: 'Admissions' },
  { to: '/admissions/lists', label: 'Admission lists', permission: 'admissions.view', section: 'Admissions' },
  { to: '/admissions/offers', label: 'Offers and matriculation', permission: 'admissions.view', section: 'Admissions' },
  { to: '/admissions/clearance', label: 'Clearance', permission: 'clearance.review', section: 'Admissions' },
  { to: '/admissions/config', label: 'Admissions configuration', permission: 'admissions.configure', section: 'Admissions' },

  { to: '/finance', label: 'Bursary dashboard', permission: 'finance.reports', section: 'Bursary' },
  { to: '/finance/schedules', label: 'Fee schedules', permission: 'fees.view', section: 'Bursary' },
  { to: '/finance/invoices', label: 'Invoices', permission: 'invoices.view', section: 'Bursary' },
  { to: '/finance/payments', label: 'Payments', permission: 'payments.view', section: 'Bursary' },
  { to: '/finance/verification', label: 'Bank payment verification', permission: 'payments.verify', section: 'Bursary' },
  { to: '/finance/refunds', label: 'Refunds', permission: 'payments.view', section: 'Bursary' },
  { to: '/finance/reconciliation', label: 'Reconciliation', permission: 'reconciliation.manage', section: 'Bursary' },
  { to: '/finance/config', label: 'Fee items and gateways', permission: 'fees.view', section: 'Bursary' },

  { to: '/registrations', label: 'Course registrations', permission: 'registration.view', section: 'Registration' },
  { to: '/registration-policies', label: 'Registration policies', permission: 'registration.view', section: 'Registration' },

  { to: '/teaching', label: 'My teaching', permission: 'results.enter', section: 'Results and exams' },
  { to: '/results', label: 'Result sheets', permission: 'results.view', section: 'Results and exams' },
  { to: '/results/amendments', label: 'Result amendments', permission: 'results.view', section: 'Results and exams' },
  { to: '/exams', label: 'Examination timetable', permission: 'exams.view', section: 'Results and exams' },
  { to: '/my-exams', label: 'My invigilation duties', permission: 'results.enter', section: 'Results and exams' },
  { to: '/results/config', label: 'Results configuration', permission: 'results.configure', section: 'Results and exams' },

  { to: '/graduation', label: 'Graduation candidates', permission: 'graduation.view', section: 'Graduation and alumni' },
  { to: '/graduation/clearance', label: 'Graduation clearance', permission: 'graduation.clear', section: 'Graduation and alumni' },
  { to: '/graduation/lists', label: 'Graduating lists', permission: 'graduation.view', section: 'Graduation and alumni' },
  { to: '/graduation/awards', label: 'Degree awards', permission: 'graduation.view', section: 'Graduation and alumni' },
  { to: '/alumni', label: 'Alumni', permission: 'alumni.view', section: 'Graduation and alumni' },
  { to: '/graduation/config', label: 'Graduation configuration', permission: 'graduation.view', section: 'Graduation and alumni' },

  { to: '/insights', label: 'Institution dashboard', permission: 'reports.view', section: 'Reports' },
  { to: '/reports', label: 'Reports and exports', permission: 'reports.view', section: 'Reports' },

  { to: '/students', label: 'Student records', permission: 'students.view', section: 'Records' },
  { to: '/persons', label: 'Person records', permission: 'persons.view', section: 'Records' },
  { to: '/staff', label: 'Staff records', permission: 'staff.view', section: 'Records' },
  { to: '/hr/events', label: 'Employment events', permission: 'staff.view', section: 'Records' },

  { to: '/users', label: 'Users and access', permission: 'users.view', section: 'Administration' },
  { to: '/roles', label: 'Roles and permissions', permission: 'users.view', section: 'Administration' },
  { to: '/integrations/moodle', label: 'Moodle integration', permission: 'integrations.view', section: 'Administration' },
  { to: '/system/health', label: 'System health', permission: 'settings.manage', section: 'Administration' },
  { to: '/audit', label: 'Audit trail', permission: 'audit.view', section: 'Administration' },
  { to: '/settings/branding', label: 'Branding', permission: 'settings.manage', section: 'Administration' },
  { to: '/settings/messages', label: 'Message templates', permission: 'settings.manage', section: 'Administration' },
  { to: '/settings/approvals', label: 'Approval chains', permission: 'workflows.manage', section: 'Administration' },
]
