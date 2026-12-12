# API

Base path `/api/v1`. JSON in and out. The SPA authenticates with a Sanctum session cookie: call
`GET /sanctum/csrf-cookie`, then send `X-XSRF-TOKEN` on writes. Optional `X-Audit-Reason` header
is stored on audit rows.

Errors are RFC 9457 problem details:

```json
{ "type": "about:blank", "title": "Validation failed", "status": 422,
  "detail": "The code has already been taken.", "request_id": "…", "errors": { "code": ["…"] } }
```

Lists are paginated (`?page=`, `?per_page=` up to 100) except where noted.

## Auth

| Method | Path | Notes |
| --- | --- | --- |
| POST | /auth/login | `{email, password}`; 5 attempts per minute per email and IP |
| POST | /auth/logout | |
| GET | /auth/me | user, effective grants, permission codes |
| POST | /auth/password/forgot | `{email}`; same reply whether or not the account exists; 5 per minute |
| POST | /auth/password/reset | `{token, email, password, password_confirmation}`; 10 characters with mixed case and a number |

## Identity

| Method | Path | Permission |
| --- | --- | --- |
| GET | /persons?q= | persons.view |
| POST | /persons | persons.manage; `409` with `matches` for possible duplicates unless `confirm_not_duplicate: true` |
| POST | /persons/duplicates | persons.manage |
| GET / PATCH | /persons/{uuid} | persons.view / persons.manage (view is access-logged) |
| GET | /users?q=&status= | users.view |
| POST | /users | users.manage; `{person_id, email, password?}` |
| GET / PATCH | /users/{uuid} | users.view / users.manage (cannot change own status) |
| GET | /users/{uuid}/grants?include_history=1 | users.view |
| POST | /users/{uuid}/grants | grants.manage over the scope; `{role, scope_type, org_unit_id?, starts_at?, ends_at?, reason}`; never to self |
| POST | /grants/{id}/revoke | grants.manage; `{reason}` |
| GET | /permissions, /roles, /roles/{code} | users.view |
| POST / PATCH | /roles, /roles/{code} | roles.manage; `{name, permissions[]}` |

## Institution

| Method | Path | Permission |
| --- | --- | --- |
| GET | /branding | public |
| PUT | /branding | settings.manage |
| GET | /org-unit-types, /org-units, /org-units/{uuid} | signed in (not paginated; tree order) |
| POST | /org-units | org_units.manage over the parent (global for a top-level unit) |
| PATCH | /org-units/{uuid} | org_units.manage over the unit and the new parent |
| GET | /academic-sessions, /academic-sessions/{id} | signed in |
| POST / PATCH | /academic-sessions, /academic-sessions/{id} | sessions.manage; `processes: {admission: "open", ...}` |
| POST | /academic-sessions/{id}/make-current, /close | sessions.manage; close needs `{reason}` and locks the session |
| POST | /academic-sessions/{id}/semesters | sessions.manage; dates must sit inside the session |
| PATCH | /semesters/{id} | sessions.manage |
| GET | /calendar-events?academic_session_id=&from=&to= | signed in |
| POST / PATCH / DELETE | /calendar-events[/{id}] | calendar.manage over the event's unit (global for university-wide) |

## Audit, workflow, notifications

| Method | Path | Permission |
| --- | --- | --- |
| GET | /audit-logs?type=&record_id=&user_id=&action=&from=&to=&cursor= | audit.view (cursor paginated) |
| GET / POST | /workflow-definitions | workflows.manage. GET adds `meta.permissions` (code, description, roles holding it). POST with `replaces: <id>` creates the next version of an active definition of the same process and retires it in one step. Stages take `due_in_hours`, and optionally `escalate_after_hours` with `escalation_permission_code` (both or neither; needs a due time; must differ from the stage's own permission) |
| GET | /workflow-definitions/{id} | workflows.manage |
| POST | /workflow-definitions/{id}/retire | workflows.manage |
| GET | /workflows/inbox | signed in; items at a stage the user can act on, including escalated stages whose fallback permission the user holds in scope |
| GET | /workflows/mine | signed in |
| GET | /workflows/{uuid} | initiator or a possible approver |
| POST | /workflows/{uuid}/actions | `{action: approve/reject/return/resubmit/cancel, remarks}` |
| GET | /notifications?unread=1 | own only |
| POST | /notifications/{uuid}/read, /notifications/read-all | own only |

## Academic setup (M2)

Catalogue reads (programmes, courses, published curricula, published offerings) are open to every
signed-in user. Writes check the permission against the record's department.

| Method | Path | Permission |
| --- | --- | --- |
| GET | /academic-config/{award-types\|study-modes\|programme-categories}?include_inactive=1 | signed in |
| POST | /academic-config/{kind} | academic_config.manage; `{code, name, level?}` |
| PATCH | /academic-config/{kind}/{code} | academic_config.manage; `{name?, active?}` |
| GET | /programmes?q=&department=&status= | signed in (not paginated) |
| POST / PATCH | /programmes[/{uuid}] | programmes.manage over the department; `study_modes: [{code, duration_years?}]`, `entry_levels: [100, 200]` |
| GET | /courses?q=&department=&level=&status=active\|retired\|all | signed in (paginated, up to 200) |
| POST / PATCH | /courses[/{uuid}] | courses.manage over the department; the code cannot change once the course has been offered |
| POST | /courses/{uuid}/requisites | courses.manage; `{course_id, type: prerequisite\|corequisite, requirement: pass\|registered}` |
| DELETE | /courses/{uuid}/requisites/{id} | courses.manage |
| GET | /curricula?programme=&status= | published and retired for all; others need curricula.view in scope |
| GET | /curricula/{uuid} | as above; includes courses, groups and approval workflow |
| POST | /curricula | curricula.manage; `{programme_id, effective_session_id, required_credit_units, based_on_id?}` |
| PATCH | /curricula/{uuid} | curricula.manage; draft or returned only |
| POST / PATCH / DELETE | /curricula/{uuid}/courses[/{id}] | curricula.manage; draft or returned only |
| POST / DELETE | /curricula/{uuid}/elective-groups[/{id}] | curricula.manage; draft or returned only |
| POST | /curricula/{uuid}/submit | curricula.manage; starts or resubmits the `curriculum_approval` workflow |
| POST | /curricula/{uuid}/publish | curricula.publish; approved only |
| POST | /curricula/{uuid}/retire | curricula.publish; `{reason}` |
| GET | /staff?q=&department=&status=&category= | staff.view, filtered to scope |
| GET | /staff/{uuid} | staff.view over the unit |
| POST | /staff | staff.manage over the unit; `person_id` or `person{…}` (409 with `matches` on possible duplicates) |
| PATCH | /staff/{uuid} | staff.manage; `employment_status` needs `reason` |
| GET | /offerings?semester=&department=&status=&q=&flagged=1 | published for all; drafts need offerings.view in scope |
| POST | /offerings | offerings.manage over the delivering unit; `{course_id, semester_id, group_code?, capacity?, delivery_mode?}` |
| POST | /semesters/{id}/offerings/generate | offerings.manage; returns `{created, linked, skipped_out_of_scope}` |
| GET / PATCH | /offerings/{uuid} | view as above; PATCH offerings.manage |
| POST | /offerings/{uuid}/publish | offerings.manage; sets `lms_shortname` |
| POST | /offerings/{uuid}/cancel | offerings.manage; `{reason}`; ends active staff assignments |
| POST / DELETE | /offerings/{uuid}/programmes[/{id}] | offerings.manage; `{programme_id, level}` |
| POST | /offerings/{uuid}/staff | offerings.allocate; `{staff_id, role, reason?}` |
| POST | /offerings/{uuid}/staff/{id}/end | offerings.allocate; `{reason}` |

## Admissions and registry (M3)

Public:

| Method | Path | Notes |
| --- | --- | --- |
| POST | /applicant/register | `{surname, first_name, other_names?, email, phone, password, password_confirmation}`; sends a verification link |
| GET | /applicant/verify/{user}/{hash} | signed link; redirects to the SPA sign-in |
| GET | /admission-exercises/open | exercises taking applications now, with programmes and documents |

Applicant (role `applicant`, permission applications.apply; own applications only):

| Method | Path | Notes |
| --- | --- | --- |
| POST | /applicant/verification-notice | resend the link |
| GET / POST | /applicant/applications | list; start `{exercise_id}` (email must be verified) |
| GET | /applicant/applications/{uuid} | includes `missing` while editable, exercise programmes and documents, offer and clearance |
| PUT | …/biodata, …/details, …/olevel, …/education | sections of the form; locked after submission unless corrections are open |
| POST | …/documents | multipart `{document_type, file}` (PDF, JPG, PNG) |
| POST | …/payments/{application_fee\|acceptance_fee} | `{reference, paid_on, evidence_document_id}` |
| POST | …/submit | 422 lists what is missing |
| POST | …/offer/accept, …/offer/decline | `{declaration: true}` / `{reason}` |
| PUT | …/onboarding | sponsor, residence, emergency contact, medical, declaration; starts clearance |
| POST | …/clearance/{item}/resubmit | `{remarks?}` after a correction request |

Staff:

| Method | Path | Permission |
| --- | --- | --- |
| GET / POST / PATCH | /admission-config/{categories\|exam-bodies\|subjects\|document-types\|clearance-units\|matric-formats}[/{id}] | read: signed in; write: admissions.configure |
| POST | /admission-config/matric-formats/preview | admissions.configure; `{programme_id (uuid), category (code), session_id, entry_level, format?}`: the next number the format in force (or the given draft `format`) would give, without using it; `in_force` says which |
| GET / PUT | /admission-config/letter-template | admissions.configure |
| GET / POST / PATCH | /admission-exercises[/{uuid}] | admissions.view / admissions.configure |
| POST | /admission-exercises/{uuid}/status | admissions.configure; `{status, reason}` |
| POST / PATCH / DELETE | /admission-exercises/{uuid}/programmes[/{id}] | admissions.configure; `{programme_id, entry_level, capacity?, rules?}` |
| PUT | /admission-exercises/{uuid}/documents | admissions.configure; `{documents: [{code, stage, required}]}` |
| GET | /admission-applications?exercise=&programme=&department=&status=&outcome=&min_score=&q= | admissions.view, filtered to scope (paginated) |
| GET | /admission-applications/export | same filters, CSV |
| GET | /admission-applications/{uuid} | admissions.view; written to the access log |
| POST | /admission-applications/{uuid}/{screen\|recommend\|hold\|reject\|open-corrections\|close-corrections} | admissions.process; `{reason}` where required |
| POST | /admission-applications/{uuid}/change-programme | admissions.change_programme; `{exercise_programme_id, reason}` |
| GET / PATCH | /admission-documents/{uuid} | download (owner or staff in scope) / review `{status, remarks?}` |
| GET | /admission-payments?status= | admission_payments.verify (the Bursary queue now uses /payments) |
| POST | /admission-payments/{uuid}/review | admission_payments.verify; `{approve, remarks?}`, delegates to the Finance bank review |
| GET / POST | /admission-lists[/{uuid}] | admissions.view / admissions.lists |
| POST / DELETE | /admission-lists/{uuid}/entries[/{application}] | admissions.lists; `{applications: [uuid]}` |
| POST | /admission-lists/{uuid}/submit | admissions.lists; starts `admission_approval` |
| GET | /admission-offers?exercise=&status= | admissions.view; includes clearance and unmet matriculation conditions |
| GET | /clearance-items?status= | clearance.review, filtered to the officer's units |
| POST | /clearance-items/{id}/review | clearance.review; `{status: under_review\|approved\|rejected\|requires_correction, remarks?}` |
| POST | /matriculations | students.matriculate; `{offers: [uuid]}` returns matriculated and skipped with reasons |
| GET | /students?q=&programme=&level=&status=&session= | students.view, filtered to scope |
| GET | /students/{uuid} | students.view |
| POST | /students/{uuid}/status | students.manage; `{status, reason, effective_on?}` |

## Finance (M4)

Public:

| Method | Path | Notes |
| --- | --- | --- |
| POST | /payments/webhooks/{paystack\|remita} | Paystack: `x-paystack-signature` HMAC-SHA512 of the body with the secret key, else 401. Remita: list of `{rrr}`; each is requeried before anything is posted. Replays are harmless |

Payer portal (permission fees.pay; own records only):

| Method | Path | Notes |
| --- | --- | --- |
| GET | /my/finance | student facts, invoices, schedules the student can request with applicable lines, statement, payment methods, bank instructions |
| POST | /my/invoices | `{schedule_id, optional_lines?: [line id]}` (matriculated or active students) |
| GET | /my/invoices/{uuid} | with lines, payments, `minimum_payment`, `gateways`, `accepts_bank` |
| POST | /my/invoices/{uuid}/pay | `{gateway, amount?}` returns `{reference, authorization_url}`; 422 if the method is not available |
| POST | /my/invoices/{uuid}/bank-payments | multipart `{amount, reference, paid_on, file}` |
| POST | /my/payments/{reference}/confirm | asks the gateway, returns the payment and `invoice_id` |
| GET | /receipts/{uuid} | the payer, or staff with payments.view |

Staff:

| Method | Path | Permission |
| --- | --- | --- |
| GET / POST / PATCH | /fee-categories[/{id}], /fee-items[/{id}] | read: signed in; write: fees.configure |
| GET | /payment-gateways | payments.view; configured flag, webhook URL, unreconciled count |
| PATCH | /payment-gateways/{code} | gateways.manage; `{enabled}`, refused without keys |
| GET / POST | /fee-schedules[?session=&status=] | fees.view / fees.configure |
| GET / PATCH | /fee-schedules/{uuid} | fees.view / fees.configure (draft or returned only) |
| POST / PATCH / DELETE | /fee-schedules/{uuid}/lines[/{id}] | fees.configure; `{fee_item, amount, mandatory?, conditions?}` |
| POST | /fee-schedules/{uuid}/submit | fees.configure; starts or resumes `fee_schedule_approval` |
| POST | /fee-schedules/{uuid}/new-version | fees.configure |
| POST | /fee-schedules/{uuid}/retire | fees.approve; `{reason}` |
| GET | /fee-schedules/{uuid}/preview?student= | fees.view; applicable lines for a matric or student number |
| GET | /invoices?q=&status=&purpose=&session=&schedule=&adjustment= | invoices.view, filtered to scope (paginated) |
| POST | /invoices/generate | invoices.manage; `{schedule_id, programme_id?, level?}` returns issued and skipped |
| GET | /invoices/{uuid} | invoices.view |
| POST | /invoices/{uuid}/cancel | invoices.manage; `{reason}`, unpaid invoices only |
| POST | /invoices/{uuid}/adjustments | invoices.manage; `{kind, amount, sponsor?, reason}` starts `fee_adjustment_approval` |
| GET | /students/{uuid}/statement | invoices.view |
| GET | /payments?q=&status=&gateway=&reconciliation= | payments.view, filtered to scope (paginated) |
| GET | /payments/{uuid} | payments.view; with events and refunds |
| POST | /payments/{uuid}/verify | payments.verify; requery an online payment |
| POST | /payments/{uuid}/review | payments.verify; `{approve, remarks?}` bank payments; not by the person who recorded it |
| GET | /payments/{uuid}/evidence | payments.view |
| POST | /payments/{uuid}/refunds | refunds.request; `{amount, reason}` starts `refund_approval` |
| GET | /refunds?status= | payments.view |
| POST | /refunds/{uuid}/process | refunds.process; `{reference}` after the money is sent |
| GET / POST | /reconciliation | reconciliation.manage; POST multipart `{gateway, file}` (CSV) |
| GET | /reconciliation/{uuid} | reconciliation.manage |
| GET | /finance/dashboard?session= | finance.reports |

## Course registration (M5)

Student (permission registration.register; own record only):

| Method | Path | Notes |
| --- | --- | --- |
| GET | /my/registration[?semester=id] | student, semester (current session's current semester by default), semesters, eligibility checklist, limits, catalogue, registration |
| PUT | /my/registration/{semester}/courses | `{offerings: [offering uuid]}`; draft or returned only; checks availability and prerequisites |
| POST | /my/registration/{semester}/submit | eligibility, load, elective group and co-requisite checks, then the approval workflow |
| POST | /my/registration/{semester}/changes | `{add?: [offering uuid], drop?: [item id], reason}` within the add/drop window; one open change at a time |

Staff:

| Method | Path | Permission |
| --- | --- | --- |
| GET | /registrations?q=&status=&level=&semester=&programme=&change= | registration.view, filtered to scope (paginated) |
| GET | /registrations/{uuid} | registration.view; with items, changes, history, workflow and current eligibility |
| POST | /registrations/{uuid}/exception | registration.override; `{reason}` lifts credit limits for this registration |
| GET | /registrations/{uuid}/form | the student, or registration.view; printable form with approvals |
| GET / POST / PATCH | /registration-policies[/{id}] | registration.view / registration.configure |

## Moodle (M5)

| Method | Path | Permission |
| --- | --- | --- |
| GET | /integrations/moodle[?check=1] | integrations.view; configured flag, connection check (site info), mapped counts, queue counts, settings |
| GET | /integrations/moodle/events?status=&type= | integrations.view (paginated) |
| POST | /integrations/moodle/events/retry, /integrations/moodle/events/{uuid}/retry | integrations.manage; requeues failed rows |
| POST | /integrations/moodle/reconcile | integrations.manage; queues missing courses and enrolments |
| PATCH | /integrations/moodle/settings | integrations.manage |

## Single sign-on (M5)

| Method | Path | Notes |
| --- | --- | --- |
| GET | /auth/oidc | public; `{enabled, label}` |
| GET | /auth/oidc/redirect (web route, not under /api/v1) | starts sign-in at the identity provider |
| GET | /auth/oidc/callback (web route) | completes sign-in; redirects to the front end, or to `/login?sso_error=` with no_account, email_not_verified, account_suspended, account_disabled, invalid_state, provider_refused, provider_unreachable or sign_in_failed |

## Results (M6)

| Method and path | Permission | Notes |
| --- | --- | --- |
| GET `my/teaching` | results.enter | the lecturer's assignments and sheet status |
| GET `offerings/{offering}/results` | assigned lecturer, or results.view in scope | opens (creates) the sheet for the lecturer |
| PUT `offerings/{offering}/results` | assigned lecturer | `{rows: [{student_id, scores: {CODE: n}, remark}]}` |
| POST `offerings/{offering}/results/submit` | assigned lecturer | every student needs a grade |
| GET `result-sheets?status=&semester=&q=` | results.view (scoped) | paginated |
| GET `result-sheets/{uuid}` | results.view | sheet, entries, grade spread, workflow, `can` |
| POST `result-sheets/publish` | results.publish | `{sheets: [uuid]}`, approved sheets only |
| GET `my/results` | results.own | published results, GPA, CGPA, standing, graduation check |
| GET `students/{student}/academic-record` | results.view | all approved results, components, amendments, earlier versions |
| POST `student-results/{uuid}/amendments` | results.amend | `{scores, remark, reason}` (reason at least 10 characters) |
| GET `result-amendments?status=&id=` | results.view (scoped) | |
| GET `results-config` | results.configure, view or enter | scales, schemes, policies |
| POST, PUT `grading-scales[/{id}]` | results.configure | bands cover 0 to 100; frozen once used |
| POST, PUT `assessment-schemes[/{id}]` | results.configure | components add up to 100; frozen once used |
| POST, PATCH `result-policies[/{id}]` | results.configure | one active policy per programme |

## Examinations (M6)

| Method and path | Permission | Notes |
| --- | --- | --- |
| GET, POST `exam-venues`, PATCH `exam-venues/{id}` | exams.view / exams.manage | |
| GET `semesters/{id}/exams` | exams.view | papers and unscheduled offerings |
| POST `semesters/{id}/exams/publish` | exams.manage | publishes draft papers |
| POST `exams`, PATCH `exams/{uuid}`, DELETE `exams/{uuid}` | exams.manage | clash checks; delete only drafts |
| POST `exams/{uuid}/invigilators`, DELETE `exams/{uuid}/invigilators/{id}` | exams.manage | `{staff_id, role}` |
| GET `exams/{uuid}/attendance` | exams.view | registered students |
| GET `my/exams` | signed in | published papers and invigilation duties |

## HR (M6)

| Method and path | Permission | Notes |
| --- | --- | --- |
| PATCH `staff/{uuid}` | staff.manage | profile corrections; `employment_status` is refused (record an event) |
| POST `staff/{uuid}/qualifications`, DELETE `.../{id}` | staff.manage | |
| POST `staff/{uuid}/events` | staff.events | `{type, effective_on, details, reason}`; starts `staff_event` |
| GET `staff-events?status=&type=&id=` | staff.view | paginated |

## Graduation (M7)

| Method and path | Permission | Notes |
| --- | --- | --- |
| GET `graduation-config` | graduation.view or configure | schemes, policies, clearance units, number formats |
| POST `degree-class-schemes`, PUT `degree-class-schemes/{id}` | graduation.configure | frozen once used by an award |
| POST `graduation-policies`, PATCH `graduation-policies/{id}` | graduation.configure | one active policy per programme |
| POST `graduation-clearance-units`, PATCH `.../{id}` | graduation.configure | target fixed, department or faculty |
| PUT `graduation-config/number-formats` | graduation.configure | `{award, certificate, alumni}` with one `{SEQ:n}` |
| GET `my/graduation` | student | checks, projected class, candidate and clearance |
| GET `students/{student}/graduation-eligibility` | graduation.view | |
| GET `graduation-candidates?session=&status=&q=` | graduation.view (scoped) | paginated |
| POST `graduation-candidates`, POST `graduation-candidates/bulk` | graduation.manage | one student, or `{session_id, programme_id, min_level}`; returns nominated count and ineligible students with reasons |
| GET `graduation-candidates/{uuid}`, POST `.../withdraw` | graduation.view / manage | |
| GET `graduation-clearances?status=` | graduation.clear (scoped to the office) | |
| POST `graduation-clearances/{id}` | graduation.clear | `{status: cleared or refused, remarks}`; remarks required to refuse |
| GET, POST `graduation-lists`; GET `graduation-lists/{uuid}` | graduation.view / manage | |
| POST, DELETE `graduation-lists/{uuid}/candidates[/{candidate}]` | graduation.manage | cleared candidates only, while editable |
| POST `graduation-lists/{uuid}/submit` | graduation.manage | re-checks eligibility; starts `graduation_list` |
| GET `degree-awards?session=&q=` | graduation.view | |
| POST `degree-awards/{uuid}/certificate` | graduation.certify | once |
| GET, POST `students/{student}/transcripts` | transcripts.issue | `{purpose, recipient}` |
| GET `transcripts/{uuid}`, POST `transcripts/{uuid}/revoke` | transcripts.issue | `{reason}` |
| GET `verify/transcripts/{code}` | public, 30 per minute | valid flag, name, matric, programme, CGPA, award; no grades |

## Alumni (M7)

| Method and path | Permission | Notes |
| --- | --- | --- |
| GET, PATCH `my/alumni` | alumni.own | self-service contact, work, association and consent fields |
| GET `alumni?q=&session=&members=` | alumni.view | email only with consent |
| GET, PATCH `alumni/{uuid}` | alumni.view / manage | |
| POST `alumni/{uuid}/engagements` | alumni.manage | `{kind, title, occurred_on, notes}` |

## Reporting (M7)

| Method and path | Permission | Notes |
| --- | --- | --- |
| GET `dashboard/overview?session=` | reports.view | sections the user may see, scoped |
| GET `reports` | reports.view | report definitions the user may run, with filters and columns |
| GET `reports/{key}?q=&session=&faculty=&department=&programme=&level=&status=&format=` | reports.view and the report's permission | `format` json (paginated), csv or xlsx (reports.export, audited) |

## Operations and settings (M7)

| Method and path | Permission | Notes |
| --- | --- | --- |
| GET `health` | public | `{status: ok}` or 503 |
| GET `system/health` | settings.manage or integrations.view | checks with status ok, warn or fail |
| GET `notification-templates`, PATCH `notification-templates/{id}` | settings.manage | `{subject, body, active}`; only the template's placeholders; mandatory templates stay on |
