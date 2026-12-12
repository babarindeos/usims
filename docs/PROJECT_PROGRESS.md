# Project progress

Current milestone: **M4 Fees and payments, in review** (M1 to M3 also awaiting merge). Next: M5 Registration and Moodle.

## Done

### M0 Setup
- Monorepo: `backend/` (Laravel 13, PostgreSQL), `frontend/` (React, TypeScript, Vite, Tailwind 4)
- `docker-compose.yml`: PostgreSQL, Redis, Mailpit, Keycloak (profile `sso`)
- CI: backend style and tests on PostgreSQL; frontend type check, lint, tests, build
- Design system tokens and components; responsive app shell

### M1 Core platform
- Person master with permanent numbers, identifier history, duplicate detection
- Users, session sign-in with rate limiting and login history, account suspension
- Roles, permission catalogue, scoped and time-boxed grants with revocation history
- Org-unit tree with materialised paths; moves re-path subtrees
- Academic sessions with six independent process statuses, one current session, closing locks
- Semesters inside session dates; academic calendar with unit-scoped events
- Branding settings applied to the SPA
- Append-only audit log with reasons, access log for person views
- Workflow engine: conditional definitions, scoped stages, maker-checker, return and resubmit
- Notification service: templates, in-app, queued mail with retries, preferences; SMS recorded as not configured
- Screens: sign-in, dashboard, structure, sessions, calendar, users and grants, roles, persons, approvals, audit trail, notifications, branding

### M2 Academic setup
- Award types, study modes and programme categories as institution-edited lists (codes fixed, entries deactivated not deleted)
- Programmes owned by a department: award, category, durations (normal, minimum, maximum), capacity, accreditation, study modes with per-mode durations, entry levels
- Course catalogue: normalised codes (`CSC 301`), credit units, level, usual semester, owning department, type, practical; prerequisites with loop detection and co-requisites
- Curriculum versions per programme: rules (required units, semester load), courses mapped by level and semester with categories, elective groups; new versions copy an earlier one
- Curriculum approval through the workflow engine (default: HOD endorsement, then Academic Planning approval; editable in workflow definitions). Versions are editable only while draft or returned; a PostgreSQL trigger rejects changes to a submitted version's courses or groups. Approved versions are published, then retired with a reason
- Minimal staff table (staff number, unit, category, rank, status) linked to the person master; status changes need a reason and raise `StaffStatusChanged`
- Course offerings per semester and group: generated from published curricula (only for departments the user manages), linked to programme cohorts, published with an LMS short name from the `lms_shortname_format` setting, cancelled with a reason
- Staff allocation by role with eligibility from the `teaching_eligible_categories` setting; staff who leave have their live assignments flagged for reassignment, and flags clear if they return
- New permissions and default role assignments; the permission seeder now adds new permissions to existing system roles without undoing institution edits
- Screens: programmes, programme detail with curriculum versions, course catalogue and detail with requisites, curriculum editor, offerings with generation, offering detail with cohorts and staff, staff records, academic configuration
- Demo data: 2026/2027 session with two semesters, B.Sc. Computer Science with a draft curriculum, six courses, four staff

### M3 Admissions to matriculation
- Configurable admission categories, O'Level bodies and grade scales, subjects, document types, clearance offices, matric number formats and the admission letter template
- Admission exercises: session, category, window, fees, capacity, acceptance window, instructions, programmes with entry levels, capacities and screening rules, required documents per stage; status changes need a reason
- Applicant self-registration with email verification; applicant portal for biodata, programme choices, next of kin, JAMB details, O'Level sittings, previous education, document uploads, bank payment recording, and submission with a list of anything missing
- Screening engine with per-programme rules; outcomes eligible, ineligible, awaiting verification, manual review; every run kept
- Processing workspace scoped to the officer's departments: filters, CSV export, document verification, rescreen, recommend, hold, reject, change programme, corrections window; every view written to the access log
- Bursary verification queue for application and acceptance fees (since M4 these are Finance invoices; see below)
- Admission lists approved through the workflow engine (committee, then approving officer); approval issues offers with stored letters; offers expire after the acceptance window
- Acceptance with a declaration, acceptance fee, onboarding form and documents, clearance by each office with correction and resubmission
- Matriculation (bulk, or automatic when `auto_matriculate` is on): student and matric numbers, identifiers, curriculum in force, append-only status history; student records with status changes
- Approval pages link to the item being approved (admission list or curriculum)
- Demo data: open 2026/2027 UTME exercise for B.Sc. Computer Science, committee, management and clearance officers

### M4 Fees and payments
- Fee categories and items (codes fixed, deactivated not deleted); amounts live only on fee schedules
- Fee schedules per session with versions, due date, late charge, instalment plan (must total 100%) and lines that are compulsory or optional, each limited by programme, faculty or department, level, admission category, study mode, residency (home or international, from `home_nationality`) and new or returning entry
- Maker-checker: Bursary drafts, the Bursar approves through the workflow engine (`fee_schedule_approval`). A PostgreSQL trigger rejects line changes once a schedule is submitted; a new version replaces the approved one only when it is itself approved
- Invoices: per student per schedule (one live invoice each), bulk generation within the officer's scope, or requested by the student with optional items; single-item invoices for admission fees. Invoice lines and ledger entries are append-only (trigger); waivers, scholarships, discounts and sponsorships are negative lines added after Bursar approval (`fee_adjustment_approval`); late charges are added once by the daily `finance:late-charges` job
- Payments: Paystack (initialize, verify, HMAC-SHA512 webhook signature) and Remita (RRR, status requery; unsigned notifications are always requeried) drivers. Keys come only from the environment; a gateway cannot be enabled without them, and the UI says so. Nothing is marked paid from a browser redirect: the return page asks the server, which asks the gateway. Settlement locks the payment row and is idempotent, so replayed webhooks post once. `finance:requery-pending` checks pending online payments every 30 minutes
- Bank payments: payer records the teller with evidence, a different Bursary officer verifies or rejects it (the recorder cannot verify)
- Receipts (RCT-YYYY-nnnnnn), a running student statement, refunds requested on a payment, approved by the Bursar (`refund_approval`) and recorded when paid out, CSV reconciliation against gateway or bank reports (matched, amount mismatch, not found, not successful)
- Bursary dashboard from real data: invoiced, collected net of refunds, outstanding, pending; by purpose, method, faculty, programme, session and fee category
- Admission fees now run on Finance invoices; Finance events update the admission payment rows. Matriculation grants the `student` role so new students reach their fees portal
- Students without an admission offer are allowed (returning students loaded from a legacy record)
- Screens: Bursary dashboard, fee schedules with conditions editor and per-student preview, invoices with bulk generation, cancellation and adjustment requests, payments, bank verification queue, refunds, reconciliation, fee items and gateways; student portal for fees, invoice payment (online where enabled, or bank teller), payment return page, printable receipts and statement
- Demo data: Bursar account (`bursar@usims.test`), seeded categories, items, approval chains, and a draft 2026/2027 school fees schedule

## Tests
- Backend: 91 feature and unit tests (M4 adds schedule maker-checker and locking, conditional invoicing, instalments and late charges, waivers, invoice access scoping, Paystack signature and webhook replay, Remita requery, bank verification by a second officer, refunds and reconciliation)
- Frontend: design-system, curriculum-editor, applicant-form and fees-portal tests; end-to-end browser walkthroughs run manually. M3: register, verify email, apply, Bursary verifies the fee, Registry verifies documents and recommends, list approved by committee and management, applicant accepts and pays, onboarding, four clearance offices approve, Registry matriculates (2026/CSC/0001). M4: Bursary submits the school fees schedule, the Bursar approves, the new student generates an invoice with optional hostel, records a bank payment for the first instalment, Bursary verifies it, and the student opens the receipt

## Known gaps carried to later milestones
- Keycloak OIDC sign-in and MFA enforcement (M5, with Moodle SSO); local passwords work now
- Workflow escalation and due-date reminders (scheduler job) not yet built
- Notification template editing screen not yet built (templates seeded)
- Org-unit edit and calendar edit screens: API done, UI covers create and list only
- Moodle course creation for published offerings waits for M5; `OfferingPublished` and staff assignment events are already raised for it
- Staff records are entered by hand until the HR module (M6) takes over; programme and course edit forms cover status changes, other edits are API-only for now
- Finance: Remita endpoint paths and hashes follow the public documentation and must be checked against the merchant's sandbox before go-live; no live gateway was called in development. Partial refunds to a gateway are paid out by hand and recorded here. No installment plans per student (plans are per schedule)
- Admissions: no matric-number preview screen yet; letter template is plain text; JAMB data is entered by the applicant (no JAMB/CAPS integration); password reset not yet built; the queue worker (`php artisan queue:work`) must run for verification emails to send

## Next tasks (M5)
1. Course registration windows, credit limits from configuration, prerequisite checks, adviser approval, fee clearance as a registration condition
2. Moodle 4.5 integration: course creation for published offerings, enrolment sync through queued, idempotent jobs, mapping tables
3. Keycloak OIDC sign-in for staff and students, MFA for privileged roles
