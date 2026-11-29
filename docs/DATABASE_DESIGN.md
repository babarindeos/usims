# Database design

PostgreSQL 16. Bigint primary keys internally, UUIDs on records exposed through the API, foreign
keys on every relation. Migrations live with their module in `backend/app/Modules/*/Database/Migrations`.

## History strategy

| Pattern | Used for |
| --- | --- |
| Effective dates (`starts_at`/`ends_at`, `effective_from`/`effective_to`) | role grants, org units; later programme membership, staff assignments |
| Supersede, never overwrite | `person_identifiers` (matric number corrections keep the old value) |
| Append-only rows | `audit_logs` (enforced by trigger), `workflow_actions`, `login_histories`, `access_logs` |
| Immutable published versions | later: curricula, fee structures, grading scales |

JSON columns hold only configuration (`workflow_definitions.conditions`, `settings.value`) and audit
snapshots.

## Tables built in M1

### Identity

| Table | Purpose | Key constraints |
| --- | --- | --- |
| persons | one row per human for life | `person_no` unique; lower(email) and phone unique among unmerged rows (partial indexes); `merged_into_person_id` for duplicate merges |
| person_identifiers | PER, APP, STU, MATRIC, STAFF, ALU, JAMB numbers with history | unique (type, value); one active per (person, type) via partial unique index |
| identifier_sequences | counters for generated numbers | unique key; incremented under `SELECT ... FOR UPDATE` |
| users | sign-in accounts linked to a person | unique person_id, email, oidc_subject; status active/suspended/disabled |
| login_histories | every sign-in attempt | indexed (user_id, created_at) |
| permissions | catalogue from `config/permissions.php` | unique code |
| roles, permission_role | named permission sets | unique code |
| role_grants | user + role + scope + window | CHECK global has no unit, org_unit has one; revoked rows kept |

### Institution

| Table | Purpose | Key constraints |
| --- | --- | --- |
| org_unit_types | university, college, faculty, department, directorate ... | unique code |
| org_units | the configurable hierarchy | materialised `path` with `varchar_pattern_ops` index for prefix scope checks; code unique among active units |
| academic_sessions | e.g. 2026/2027 with six independent process statuses | one current session (partial unique index); ends_on > starts_on |
| semesters | periods inside a session with registration, add/drop, exam and result dates | unique (session, code) and (session, sequence) |
| calendar_events | dated events, university-wide or for one unit | indexed (session, starts_on) |
| settings | branding and other institution settings | unique key |

### Audit, workflow, notifications

| Table | Purpose |
| --- | --- |
| audit_logs | actor, action, record, before/after, reason, IP, request id; trigger blocks UPDATE and DELETE |
| access_logs | reads of sensitive records |
| workflow_definitions, workflow_stages | configurable approval chains; stage carries the approver permission |
| workflow_instances | one per submission; reference `WF-YYYY-NNNNNN`; status in_progress/returned/approved/rejected/cancelled |
| workflow_actions | every decision with user, role, remarks, from/to status, unique reference |
| notification_templates | per event code and channel, with `{{ placeholders }}` |
| user_notifications | in-app notifications |
| notification_deliveries | mail and SMS delivery log with attempts and errors |
| notification_preferences | opt-outs for non-mandatory notifications |

## Tables built in M2

### Programmes
| Table | Purpose |
| --- | --- |
| award_types, study_modes, programme_categories | institution-defined lists; `code` fixed, `active` flag |
| programmes | code, name, owning org unit, award, category, normal/min/max duration (CHECK min ≤ normal ≤ max), capacity, accreditation, status |
| programme_study_modes | modes a programme runs in, optional duration override |
| programme_entry_levels | levels new students can enter at (100, 200 for direct entry, …) |

### Staff
| Table | Purpose |
| --- | --- |
| staff | one row per person employed: staff number, org unit, category, rank, employment status, source (`manual`, `demo`, later `hr`) |

### Curriculum
| Table | Purpose |
| --- | --- |
| courses | catalogue: code (`CSC 301`, unique), title, units, level, usual semester, owning department, type, practical hours, status |
| course_requisites | prerequisite or co-requisite pairs; CHECK not self; loops refused in `CourseService` |
| curriculum_versions | per programme, numbered; first entry session, rules, status (draft, in_review, returned, approved, published, retired, rejected), `based_on_id` |
| elective_groups | named groups with minimum and maximum units per level and semester |
| curriculum_courses | course placement in a version: level, semester, category, units copied at mapping time, optional elective group |

Trigger `curriculum_locked_guard` rejects inserts, updates and deletes on `curriculum_courses` and
`elective_groups` unless the parent version is `draft` or `returned`, so a submitted or published
curriculum cannot change even outside the application.

### Offerings
| Table | Purpose |
| --- | --- |
| course_offerings | a course in a semester and group (unique together); delivering unit, capacity, registration window override, delivery mode, status, LMS short name (unique, set on publish) |
| course_offering_programmes | programme cohorts (programme + level) taking the offering |
| course_offering_staff | staff roles on an offering with effective dates; ended rows keep `end_reason` and `ended_by`; `flagged_at` marks assignments to reassign. Partial unique index on active (offering, staff, role) |

Settings used: `teaching_eligible_categories` (default `["academic"]`), `lms_shortname_format`
(default `{code}-{session}-{semester}{group}`).

## Tables built in M3

### Admissions configuration
| Table | Purpose |
| --- | --- |
| admission_categories | UTME, direct entry, postgraduate, transfer…; `requires_jamb` |
| exam_bodies, exam_grades | O'Level bodies with their own grade scales (points, `is_credit`) |
| olevel_subjects | subjects used by O'Level, UTME and screening rules |
| document_types | uploadable documents with size limit and `needs_verification` |
| clearance_units | clearance offices; `target` fixed, department or faculty; order |
| admission_exercises | session, category, window (CHECK closes after opens), fees, capacity, acceptance days, instructions, status |
| exercise_programmes | programme + entry level per exercise with capacity and `rules` JSON (unique together) |
| exercise_documents | document types required at the application or onboarding stage |

### Applications
| Table | Purpose |
| --- | --- |
| applications | one per person per exercise; application number issued on submission, choices, next of kin, JAMB details, screening outcome, corrections flag |
| application_status_history | every status change with reason and user |
| application_documents | uploads; a new upload supersedes the old one (`superseded_at`), review status and remarks |
| olevel_sittings, olevel_results | sittings and graded subjects |
| education_records | previous qualifications |
| screening_results | each screening run with its checks and the rules used |
| admission_payments | application and acceptance fees: amount, status, bank reference, evidence, verifier. Partial unique index on (method, reference) for non-rejected rows |
| admission_lists, admission_list_entries | lists of recommended applicants sent through the approval workflow |
| admission_offers | admission number, programme, entry level, accept-by date, status, stored letter, onboarding JSON |
| clearance_items, clearance_actions | one item per office per offer, with every review action kept |

### Registry
| Table | Purpose |
| --- | --- |
| matric_formats | format strings, optionally limited to an admission or programme category |
| students | student number, matric number (unique), person, offer (unique), programme, category, admission session, curriculum, entry and current level, status |
| student_status_history | append-only (PostgreSQL trigger rejects UPDATE and DELETE); effective date, reason, user |

Settings used: `admission_letter_template`, `auto_matriculate` (default false). Identifier
sequences: `APP`, `ADM`, `STU`, `matric:<prefix>`.

### Finance
| Table | Purpose |
| --- | --- |
| fee_categories, fee_items | named charges; codes fixed; items reference a category |
| fee_schedules | session, name, version, `based_on_id`, status (draft, in_review, returned, approved, rejected, retired), due date, late charge and date, instalments JSON |
| fee_schedule_lines | item, amount, compulsory flag, conditions JSON; trigger rejects changes unless the schedule is draft or returned |
| payment_gateways | `bank`, `paystack`, `remita` with an enabled flag only (keys live in the environment) |
| invoices | invoice number, person, student, session, schedule, purpose, total, amount paid, status (unpaid, part_paid, paid, cancelled), snapshot JSON; partial unique index allows one live invoice per student per schedule |
| invoice_lines | charges, adjustments and late charges as signed amounts; append-only (trigger) |
| fee_adjustments | waiver, scholarship, discount or sponsorship requests with approval status |
| payment_transactions | our reference, gateway and gateway reference (unique per gateway while not failed), amount, amount received, refunded amount, status, evidence, verification response, reconciliation status; deletes rejected by trigger |
| payment_events | every initiation, webhook, requery and manual review with signature result; append-only |
| receipts | one per successful transaction; append-only |
| ledger_entries | debit and credit per person, invoice and transaction; append-only |
| refunds | requested amount and reason, approval status, payout reference |
| reconciliation_runs, reconciliation_lines | imported reports and the outcome of each line |

`students.study_mode` was added for fee conditions, and `students.admission_offer_id` is now
nullable for students loaded from a legacy record. `admission_payments.invoice_id` links admission
fees to their invoice. Settings: `home_nationality`, `bank_payment_instructions`. Identifier
sequences: `invoice:YYYY`, `receipt:YYYY`, `payment`.

## Tables built in M5

| Table | Purpose |
| --- | --- |
| registration_policies | name, programme (optional), level (optional), min and max units, fee requirement (none, first_installment, full), require_curriculum, include_outstanding, active; one active policy per programme and level (unique index) |
| course_registrations | uuid, student, semester, session, level, curriculum version, status (draft, in_review, returned, approved, rejected), limits applied, exception reason and grantor, submitted and approved times; one per student per semester |
| course_registration_items | offering, course, credit units, category, status (selected, registered, dropped), the change that added or dropped it, registered and dropped times; one live item per course (partial unique index); deletes allowed only while the registration is a draft or returned (trigger) |
| registration_changes | add/drop requests: offerings to add, items to drop, reason, status (in_review, returned, applied, rejected, cancelled) |
| course_registration_history | every submission, approval, return, exception and change; append-only (trigger) |
| lms_user_maps | person and kind (student or staff) to Moodle user id, external id (idnumber), username, suspended |
| lms_course_maps | offering to Moodle course id and shortname |
| lms_enrolments | offering, person, Moodle role, state (active, suspended, removed) |
| lms_sync_events | outbox: type, summary, payload, status (pending, processing, succeeded, failed), attempts, next attempt, last error, result |

Settings: `lms_provision_statuses`, `lms_drop_action`, `lms_role_map`, `lms_role_ids`,
`lms_course_category_id`, `lms_auth`, `lms_max_attempts`.

## Tables built in M6

| Table | Purpose |
| --- | --- |
| grading_scales, grade_bands | named scales; bands with grade, score range, point, passed, remark |
| assessment_schemes, assessment_components | named schemes; components with code, name, maximum score, order |
| result_policies | programme (optional for the default), scale, scheme, probation and withdrawal CGPA thresholds, active; one active policy per programme |
| result_sheets | uuid, offering (unique), scale, scheme, status (draft, in_review, returned, approved, published), submitted, approved and published times and users |
| result_entries | sheet, student, scores (jsonb), remark (absent, incomplete), total, grade, point, passed, entered by; updates refused unless the sheet is draft or returned (trigger) |
| student_results | uuid, student, course, offering, sheet, session, semester, level, credit units, scores, remark, total, grade, point, passed, version, supersedes, superseded_at, amendment, published_at; append-only except setting superseded_at and published_at once (trigger) |
| result_amendments | uuid, result, new scores and remark, reason, status (in_review, returned, applied, rejected), requester, applied time |
| exam_venues | code, name, capacity, org unit, active |
| exam_papers | uuid, semester, offering (unique), venue, starts and ends, status (draft, published), notes |
| exam_invigilators | paper, staff, role (chief, invigilator) |
| staff (extended) | appointment number and date, employment type, cadre, grade level, step, position, reporting officer, confirmed_on, exited_on, exit reason |
| staff_qualifications | kind (qualification, certification, membership, publication), title, institution, field, year |
| staff_events | uuid, staff, type, effective date, details, before (previous values), reason, status (in_review, returned, applied, rejected), recorded by, applied time; frozen once applied or rejected (trigger) |

`registration_policies` gains `prerequisite_basis` (passed or registered). Setting: `result_entry_roles`.

## Tables built in M7

| Table | Purpose |
| --- | --- |
| degree_class_schemes, degree_classes | named schemes; classes with name, minimum CGPA, order |
| graduation_policies | programme (optional for the default), scheme, minimum CGPA, minimum semesters, fees cleared, active; one active policy per programme (partial unique index) |
| graduation_clearance_units | code, name, target (fixed office, student's department, student's faculty), org unit, instructions, order, active |
| graduation_lists | uuid, session, faculty (optional), title, status (draft, in_review, returned, approved, rejected), award date, creator, submitted and approved times |
| graduation_candidates | uuid, student, session, list, status (clearance, cleared, listed, awarded, withdrawn), CGPA, degree class, units earned, eligibility checks (jsonb), nominated by, withdrawal reason; one live candidate per student |
| graduation_clearances, graduation_clearance_actions | one row per candidate and unit with office, status and remarks; every decision appended (trigger) |
| degree_awards | uuid, award number, student, programme, session, list, award, programme name, class, scheme, CGPA, award date, certificate number, time and user; only the certificate fields may be set, once (trigger) |
| transcript_issues | uuid, student, verification code, purpose, recipient, snapshot (jsonb), issued by and at, revoked at and reason; only revocation may be set, once (trigger) |
| alumni | uuid, person, student, alumni number, graduation session, programme, faculty, award, class, email, phone, address, country, employer, occupation, association member, chapter, joined on, consent to contact |
| alumni_engagements | alumnus, kind (event, mentoring, donation pledge, survey, career update, other), title, date, notes, recorded by |

`workflow_instances` gains `reminded_at`; `notification_templates` gains `variables` (placeholders the sending code
supplies) and `updated_by`. Settings: `award_number_format`, `certificate_number_format`, `alumni_number_format`.
Backups are files, not tables (`BACKUP_PATH`).

## Changing the schema

Every module adds its tables through its own migrations; history tables are never rewritten. New
tables are documented here in the same pull request.
