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

### M5 Course registration, Moodle and single sign-on
- Registration policies per programme and level (most specific active policy wins): credit limits (else the curriculum version's semester limits), fee condition (none, first instalment, full school fees, checked from Finance invoices), curriculum required, carry-overs offered
- Eligibility checklist shown to the student: record status, session course registration process open, semester not closed, registration or add/drop window dates, fee condition, curriculum and level
- Catalogue from the student's curriculum: courses of the current level and semester plus outstanding lower-level courses, with the published offering, seats, elective groups, co-requisites, and the reason a course cannot be taken (prerequisite not yet registered, not offered, class full, already taken). Prerequisites use "previously registered" until results arrive in M6
- Submission checks the load against limits (unless an exception was granted by `registration.override`), elective group limits and co-requisites, then starts `course_registration` (course adviser, then HOD; chains are configurable and can be conditioned on programme, level or department). Approval registers the items, activates a matriculated student and raises `CourseRegistrationApproved`
- Add/drop within its window as a change request (`registration_change` workflow, adviser by default); dropped items are end-dated, never deleted (trigger), and a history table records every step (append-only)
- Printable registration form with the approvals taken from the workflow
- Moodle 4.5 through its REST web services only: an outbox table (`lms_sync_events`) written in the same transaction as the change, a queued job per row, and a per-minute sweep. Handlers look Moodle up by idnumber before creating, so replays never duplicate users, courses or enrolments. Failures back off (1, 2, 4 ... minutes, capped at 6 hours) and are marked failed after the configured attempts; ICT retries them from the dashboard. An hourly reconciler queues published offerings without a Moodle course and registered students without an enrolment. Users, courses and enrolments are mapped in `lms_user_maps`, `lms_course_maps`, `lms_enrolments`. If `MOODLE_URL` and `MOODLE_TOKEN` are not set, nothing is sent and the dashboard says so
- Events handled: published offering (course), staff assignment and end (teacher roles via a configurable role map), approved registration and add/drop (student enrolment, suspend or unenrol on drop by policy), student status changes (create or suspend the Moodle account)
- OpenID Connect sign-in (Keycloak or any compliant provider): authorization code with PKCE, state and nonce; ID token issuer, audience, expiry and nonce checked; accounts matched by verified email only and never created by sign-on; every attempt logged. The login page shows the button only when `OIDC_ISSUER`, `OIDC_CLIENT_ID` and `OIDC_CLIENT_SECRET` are set. MFA is enforced in the identity provider
- Screens: student "My courses" (eligibility, catalogue selection with live unit total, submit, add/drop, history, printable form); staff course registrations list and detail with credit-load exceptions; registration policies; semester registration and add/drop windows on the sessions screen; Integrations > Moodle (connection check, mapped counts, queue with retry, reconcile, sync policy); approvals link to the registration
- Demo data: course adviser account (`cscadviser@usims.test`), default policy (first instalment required), registration approval chains
- Setup guide for Moodle and Keycloak: `docs/INTEGRATIONS_SETUP.md`

## Tests
- Backend: 105 feature and unit tests (M5 adds registration eligibility, limits, exceptions, approval chain, add/drop history, department scoping; Moodle sync against a faked Moodle HTTP API covering creation, replay without duplicates, not-configured behaviour, back-off, failure and retry, drop suspension and dashboard permissions; OIDC state, nonce, audience, expiry, PKCE and account matching. M4 added schedule maker-checker and locking, conditional invoicing, instalments and late charges, waivers, invoice access scoping, Paystack signature and webhook replay, Remita requery, bank verification by a second officer, refunds and reconciliation)
- Frontend: design-system, curriculum-editor, applicant-form and fees-portal tests; end-to-end browser walkthroughs run manually. M3: register, verify email, apply, Bursary verifies the fee, Registry verifies documents and recommends, list approved by committee and management, applicant accepts and pays, onboarding, four clearance offices approve, Registry matriculates (2026/CSC/0001). M4: Bursary submits the school fees schedule, the Bursar approves, the new student generates an invoice with optional hostel, records a bank payment for the first instalment, Bursary verifies it, and the student opens the receipt. M5: Academic Planning opens course registration, sets the semester windows and the credit limits, the student registers for the first-semester courses, the course adviser and HOD approve, the student sees the approved registration and prints the form, and ICT sees the Moodle changes queued (Moodle not configured in development)

## Known gaps carried to later milestones
- Moodle and Keycloak were exercised only against faked HTTP APIs: no live Moodle or Keycloak was reachable in development. Follow `docs/INTEGRATIONS_SETUP.md` and run the connection check before go-live
- Prerequisites count a course as satisfied once registered; pass-based prerequisites arrive with results (M6). No timetable clash checks yet
- Workflow escalation and due-date reminders (scheduler job) not yet built
- Notification template editing screen not yet built (templates seeded)
- Org-unit edit and calendar edit screens: API done, UI covers create and list only
- Staff records are entered by hand until the HR module (M6) takes over; programme and course edit forms cover status changes, other edits are API-only for now
- Finance: Remita endpoint paths and hashes follow the public documentation and must be checked against the merchant's sandbox before go-live; no live gateway was called in development. Partial refunds to a gateway are paid out by hand and recorded here. No installment plans per student (plans are per schedule)
- Admissions: no matric-number preview screen yet; letter template is plain text; JAMB data is entered by the applicant (no JAMB/CAPS integration); password reset not yet built; the queue worker (`php artisan queue:work`) must run for verification emails to send

## Next tasks (M6)
1. Results: score entry by lecturers (or import from Moodle gradebook), moderation, HOD and faculty approval through workflows, configurable grading scales, GPA and CGPA, carry-over detection feeding registration prerequisites
2. Transcripts and result slips
3. HR: staff records maintained by the HR module (appointments, promotions, leave, exits) replacing hand entry
