# Architecture

USIMS is one Laravel application split into domain modules, plus one React SPA. The full Phase 0
review (decisions, ERD, workflows, risks) is in the project's architecture document; this file
records what is built.

## Modules (backend/app/Modules)

| Module | Owns | Status |
| --- | --- | --- |
| Core | module wiring, shared contracts (`BelongsToOrgUnit`), UUID trait, error format | M1 |
| Identity | persons, identifiers, users, roles, permissions, role grants, sign-in | M1 |
| Institution | org-unit tree, sessions, semesters, calendar, settings and branding | M1 |
| Audit | append-only audit log, access log, request audit context | M1 |
| Workflow | definitions, stages, instances, actions; the approval engine | M1 |
| Notifications | templates, in-app notifications, mail deliveries, preferences | M1 |
| Programmes | award types, study modes, programme categories, programmes | M2 |
| Curriculum | courses, requisites, curriculum versions, elective groups; curriculum approval | M2 |
| Offerings | course offerings, cohort links, staff assignments | M2 |
| Staff | minimal staff record linked to the person master (HR extends it in M6) | M2 |
| Admissions | admission configuration, exercises, applications, screening, payments recorded for verification, admission lists, offers, onboarding, clearance | M3 |
| Registry | matric number formats, students, student status history; matriculation | M3 |
| Finance, Registration, Results, Graduation, Integrations, Reporting | later milestones | planned |

Each module holds `Models`, `Services`, `Http/{Controllers,Requests,Resources}`, `Events`,
`Database/Migrations` and a `routes.php` mounted under `/api/v1` by
`Core/Providers/ModuleServiceProvider`.

## Identity

- `persons` is the single permanent record of a human (`PER-000123`). Applicant, student, staff and
  alumni records will point to it.
- `person_identifiers` stores every human-readable number with issue and supersede dates; one
  active value per type, enforced by a partial unique index.
- `IdentifierService::next()` hands out sequence numbers under a row lock, so concurrent requests
  never get the same number (used for person, workflow and later matric numbers).
- New persons are checked for possible duplicates (email, phone, or names plus date of birth). The
  API answers `409` with the matches until the officer confirms.

## Access control

A grant is user + role + scope (`global` or one org unit) + validity window, never deleted
(revoked grants are end-dated). `AccessService::allows($user, 'permission', $target)` returns true
when an effective grant's role has the permission and the grant's unit path is a prefix of the
target's unit path. Org units store a materialised path (`/1/4/17/`), so "this department and
everything below it" is a string-prefix check, and moving a unit re-paths its subtree.

`Gate::before` routes every ability shaped like `module.action` to `AccessService`, so controllers
call `Gate::authorize('org_units.manage', $unit)`. Records implement `BelongsToOrgUnit` to say which
unit owns them. Suspended users hold no permissions. Nobody can grant a role to themselves, and the
System Administrator role carries no academic or financial approval permissions by default.

## Workflow engine

- A definition belongs to a process (`course_registration`, `fee_structure_approval` ...), has
  optional conditions (`{"department": "CSC"}`) and ordered stages. The most specific matching
  active definition is used.
- Each stage names the permission an approver needs; it is checked against the subject record's
  org unit, so "HOD of this department" is a scoped grant, not code.
- Actions: approve, reject and return (reason required), resubmit and cancel (initiator only).
- Maker-checker: the initiator cannot approve their own submission unless the definition allows it.
- One open instance per record. Every action is stored with user, role, remarks and a reference.
- `WorkflowCompleted` is dispatched on approval or rejection; modules listen for their process.

## Academic setup (M2)

- Curriculum versions move draft → in_review → approved → published → retired (or returned,
  rejected). `CurriculumService::submit` starts the `curriculum_approval` workflow; the
  `SyncCurriculumWithWorkflow` listener maps every `WorkflowStageChanged` back onto the version.
  Stages and approvers are data in `workflow_definitions`, seeded with HOD then Academic Planning.
- Edit rules are enforced twice: the service refuses changes outside draft/returned, and a database
  trigger refuses them at the table level.
- Offerings are generated from published curricula for the semester's sequence. Generation is
  scoped per course: a user only creates offerings for departments they manage, and the result
  says how many were left for others.
- Staff eligibility and LMS short names come from settings, not code. Staff status changes raise
  `StaffStatusChanged`; `FlagAssignmentsOnStaffChange` (Offerings) flags live assignments rather than
  ending them, so a person decides who takes over. `OfferingPublished`, `StaffAssigned` and
  `StaffAssignmentEnded` are the hooks the Moodle integration will use in M5.

## Admissions to matriculation (M3)

- Applicants register themselves (`/applicant/register`), verify their email through a signed link
  (redirected to `FRONTEND_URL/login?verified=1`) and then hold only the `applicant` role. They reach
  their own applications only; every other id returns 404. Applicant-only accounts get their own
  navigation in the SPA.
- An exercise fixes session, category, window, fees, acceptance days, programmes with capacities and
  screening rules, and the documents required at application and at onboarding. Status: draft,
  scheduled, open, suspended, closed; `effectiveStatus()` also honours the dates.
- `ScreeningEngine` evaluates the rule keys stored per exercise programme (minimum UTME score,
  required UTME subjects, O'Level credit subjects, credit count, sittings, verified documents, manual
  review). Each check passes, fails, or is pending; the outcome is `eligible`, `ineligible`,
  `pending_verification` or `manual_review`. Screening runs on submission (`ScreenOnSubmission`)
  and on request, and every run is kept in `screening_results`.
- Fees: no gateway is configured yet, so candidates record a bank payment with evidence and Bursary
  verifies it. Nothing is simulated; M4 gateways will settle the same `admission_payments` rows.
- Recommended applicants go on an admission list. `AdmissionListService::submit` checks capacity and
  starts the `admission_approval` workflow (committee recommendation, then approval; editable as
  data). `AdmissionWorkflowListener` syncs the list and, on approval, `OfferService` issues offers
  with letters built from the `admission_letter_template` setting. Issued letters are stored and do
  not change. Offers lapse after the acceptance window (`admissions:expire-offers`, daily).
- After acceptance and onboarding, one clearance item is created per active clearance unit,
  routed to a fixed office or to the candidate's department or faculty. When all are approved,
  `ClearanceCompleted` fires; Registry matriculates in bulk, or automatically when the
  `auto_matriculate` setting is true.
- `MatriculationService` refuses offers with unmet conditions, creates the student, issues STU and
  MATRIC identifiers, attaches the curriculum in force, and starts the append-only status history.
  `MatricNumberService` builds numbers from the most specific active format; tokens are
  `{YEAR} {YY} {DEPT} {FAC} {PROG} {CAT} {LEVEL} {SEQ:n}` and each prefix has its own row-locked
  sequence.

## Audit

Models with the `Auditable` trait write `created`, `updated` (only changed fields, before and after)
and `deleted` rows. The API reads an optional `X-Audit-Reason` header into the row. Passwords and
tokens are never written. A PostgreSQL trigger rejects any update or delete on `audit_logs`.
Viewing a person record writes an `access_logs` row.

## API conventions

- Versioned paths `/api/v1/...`, JSON, UUIDs for records exposed outside the system.
- Errors use RFC 9457 problem details: `{type, title, status, detail, request_id, errors?}` with
  `Content-Type: application/problem+json`. Every response carries `X-Request-Id`.
- SPA authentication is a Sanctum session cookie with CSRF protection; sign-in is rate limited
  (5 per minute per email and IP) and every attempt is logged.

## Front end (frontend/src)

- `lib/api.ts` — fetch client (cookies, XSRF, audit reason header, problem details to `ApiError`)
- `app/` — auth context (`can()` drives navigation only), branding, navigation
- `design-system/` — tokens in `index.css`, form fields, buttons, cards, data table, badges
- `layout/AppShell.tsx` — sidebar built from the user's permissions, responsive to phone width
- `modules/<area>/` — pages per backend module

## Finance (M4)

- `FeeAssessment` decides which schedule lines apply to a student from facts (programme, org-unit
  ancestors, level, admission category, study mode, residency, new or returning); the facts are
  stored on the invoice snapshot so later schedule changes never alter an issued invoice.
- `InvoiceService` issues invoices and only ever appends lines; totals and status are recomputed
  from lines and payments. `LedgerService` writes debit and credit entries (append-only trigger).
- Payments: every attempt is a `payment_transactions` row. `PaymentService::settle` is the only
  place money is posted: it locks the row, returns early if it is no longer pending, then writes
  status, invoice payment, receipt and ledger credit in one database transaction, and raises
  `PaymentSucceeded` (and `InvoiceSettled` when the balance reaches zero) after commit. Webhooks,
  the payer's return page, the requery job and Bursary's "check" button all go through `verify`,
  which asks the gateway server to server; nothing trusts a redirect or an unsigned payload.
- Gateways implement `Finance\Gateways\PaymentGateway` (`initiate`, `verify`, `webhookReferences`).
  Credentials come from `config/services.php` (environment only). `payment_gateways` rows hold only
  the enabled switch; `bank` is a manual method verified by a second officer.
- Admissions reaches Finance through `InvoiceService` and `PaymentService`, and Finance events
  (`InvoiceSettled`, `BankPaymentRejected`) update `admission_payments`; Finance never writes
  admissions tables.

## Course registration (M5)

- `RegistrationRules` is read-only: it picks the policy, computes limits, builds the eligibility
  checklist and the catalogue for a student and semester. `RegistrationService` changes state:
  selection, submission (load, elective and co-requisite checks, then the workflow), exceptions,
  and add/drop changes. Workflow outcomes come back through `RegistrationWorkflowListener`.
- Fee conditions are asked of Finance through `FeeClearance::check`; Registration never reads
  invoice tables itself.
- `CourseRegistrationApproved` and `RegistrationChanged` are raised after commit. Registry
  (`ActivateOnRegistration`) activates the student; Lms (`QueueMoodleSync`) queues Moodle work.

## Moodle (M5)

- Lms module owns the mapping tables and `lms_sync_events` (an outbox). Listeners only write
  outbox rows; `ProcessLmsEvent` jobs and the `lms:sync` sweep call `LmsSyncProcessor`, which talks
  to Moodle through `MoodleClient` (REST web services, documented core functions only).
- Each handler looks the object up in Moodle by idnumber (student or staff number, offering uuid)
  before creating it, and records the mapping, so any row can be replayed safely.
- `LmsReconciler` (`lms:reconcile`, hourly) finds what should exist in Moodle but has no mapping
  or event, and queues it. Sync policy (who gets accounts, drop behaviour, role ids and role map,
  course category, auth method, attempts) lives in settings edited on the dashboard.

## Single sign-on (M5)

`OidcController` implements the OpenID Connect authorization code flow with PKCE on web routes
(`/auth/oidc/redirect`, `/auth/oidc/callback`) so state, nonce and verifier live in the server
session. It signs into the same session guard Sanctum uses for the SPA. Users are matched by a
verified email claim; access still comes only from USIMS role grants.

## Results (M6)

`app/Modules/Results`. `ResultService` owns the sheet life cycle: `sheetFor` creates one sheet per offering with an
entry per registered student (via `RegistrationService::registeredOn`), using the scale and scheme of the
programme's result policy (`ResultsConfig::policyFor`). `GradeCalculator` turns component scores and remarks into
total, grade, point and pass. `submit` starts `result_approval`; `ResultsWorkflowListener` calls `syncFromWorkflow`
which, on approval, writes `student_results` version 1. `publish` stamps `published_at` and raises `ResultsPublished`
(notifications). Amendments start `result_amendment` and `applyAmendment` supersedes the current version.
`AcademicRecord` computes GPA, CGPA, standing, carry-overs, outstanding courses and the graduation check, and is the
service Registration calls for passed and failed courses. Postgres triggers lock entries outside draft or returned
sheets and keep student results append-only (only `superseded_at` and `published_at` may be set, once).

## Examinations (M6)

`app/Modules/Exams`. `ExamTimetable::schedule` validates dates against the semester, capacity against registered
students, venue overlap, shared-student overlap and invigilator overlap before creating or moving a paper. Papers are
drafts until published per semester; `my/exams` shows published papers only.

## HR (M6)

`HrService::record` validates an employment event per type, allows one pending event per staff member and starts
`staff_event`. On approval `apply` stores the previous values in `before`, updates the record through
`StaffService::update` (which raises `StaffStatusChanged`), and marks the event applied. Exits are handled by
listeners: Offerings flags the person's assignments, Identity's `RevokeAccessOnStaffExit` ends staff role grants. Moodle
teacher roles end when the department ends the flagged assignment (the existing assignment-ended sync); staff Moodle
accounts are not suspended automatically yet.

## Graduation (M7)

`app/Modules/Graduation`. `GraduationService::eligibility` combines the programme's `GraduationPolicy` with the
Results module's `AcademicRecord` summary, Registration's `registeredOfferingsFor` and Finance's
`FeeClearance::outstanding`, all through their services. `nominate` creates a candidate and one clearance per active
clearance unit, resolving department and faculty targets from the student's programme. Lists start `graduation_list`;
`GraduationWorkflowListener` calls `syncFromWorkflow`, and approval creates `DegreeAward` rows, calls
`StudentService::graduate` (Registry owns the status change and its history) and dispatches `DegreeAwarded` after
commit. Numbers come from setting formats through `IdentifierService` sequences keyed by prefix. `TranscriptService`
snapshots the published record and award; `verify` is a public, rate-limited lookup that returns no grades.

## Alumni (M7)

`app/Modules/Alumni`. `CreateAlumnusOnAward` listens to `DegreeAwarded`: it creates the alumni record and number,
issues an `ALUMNI` person identifier and grants the `alumnus` portal role. Graduates edit only the self-service
fields; staff list and engage under `alumni.view` and `alumni.manage`.

## Reporting (M7)

`app/Modules/Reporting` is read-only: `ReportingService::overview` and `ReportCatalogue::query` aggregate other modules'
tables with query builders and never write. Scope comes from `reports.view` grants (programmes and org units in the
user's subtree); each section and report also needs the owning module's view permission, and finance figures need a
global `finance.reports`. Exports stream CSV (with BOM, formulas neutralised) or Excel (OpenSpout) and write an audit
entry. PDF is the browser's print of the report page.

## Operations (M7)

`Core/Http/Middleware/SecurityHeaders` adds headers to every response (strict CSP and no-store for the API, HSTS on
HTTPS). `Core/Services/SystemHealth` backs `GET /api/v1/system/health` and `usims:health`; a scheduled heartbeat proves
the scheduler runs. `Core/Services/DatabaseBackup` runs `pg_dump` and verifies the dump. `WorkflowReminders` notifies
the users who can act on approvals past their stage's `due_in_hours`. Password reset uses Laravel's broker with the
notification service. Deployment layout: nginx serves the SPA build and passes `/api`, `/sanctum`, `/auth/oidc` and
`/up` to PHP-FPM; queue worker and scheduler run as systemd services (`deploy/`).

## Integration pattern

Inbound gateway notifications are authenticated (signature) or confirmed by requery before use,
and posting is idempotent. Calls that start a payment are made while the payer waits, and a
failure is shown to them rather than retried. Background integrations (Moodle) run as queued,
idempotent jobs from an outbox with back-off, retries and mapping tables. No integration is simulated:
unconfigured channels are recorded as skipped or shown as not configured (see SMS in
`NotificationService` and the gateway screen).
