# Administrator guide: setting up an institution

USIMS ships with no institution policy hard-coded. This guide walks an ICT administrator and the
policy owners through the configuration screens, in the order the data depends on each other.
Screen names are as they appear in the sidebar.

## 1. Identity and access (ICT)

- **Branding**: institution name, portal title, logo URL and colours.
- **Users and access**: create staff accounts from person records; each account gets role grants.
  A grant has a role, a scope (the whole university, or one faculty, college, department or office
  and everything below it) and optional start and end dates. Revoking a grant keeps its history.
- **Roles and permissions**: the seeded roles are listed with their permissions. Grant the narrowest
  scope that lets the person do the job: a head of department is scoped to the department, a
  faculty officer to the faculty, Registry and Bursary officers to the whole university.
- **Message templates**: wording of every email and in-app notice. Placeholders such as
  `{{ name }}` are listed under each template; unknown placeholders are refused. Messages marked
  "always sent" (password reset, email verification, admission offers) cannot be switched off.
- **Approval chains**: every approval process (admission lists, fee schedules, registrations, result
  sheets, curricula, graduating lists, staff events and others) with its stages. For each stage,
  choose who decides (a permission; the screen shows which roles hold it), how many hours it has
  before reminders start, and optionally who it escalates to and after how many more hours. An
  escalated stage can be decided by either group; the escalation is recorded on the approval.
  **Change** saves a new version and retires the old one; approvals already under way keep the
  stages they started with. Retiring a chain without a replacement stops new submissions for it.
- Single sign-on and Moodle are configured through the server environment
  (`docs/INTEGRATIONS_SETUP.md`); their screens show whether they are configured.

## 2. Institution structure (ICT and Registry)

- **Organisation structure**: university, colleges or faculties, departments, directorates and
  units, with heads. Scope checks follow this tree, so build it before granting scoped roles.
- **Sessions and semesters**: academic sessions with dates, the current session, semesters and the
  open or closed state of each process (admission, registration, result entry).
- **Academic calendar**: events per session.

## 3. Academic set-up (Academic Planning)

- **Academic configuration**: award types, study modes and programme categories.
- **Programmes**: each with its department, award, duration and status.
- **Course catalogue**: courses with credit units and owning department.
- **Curricula**: per programme, a versioned list of courses by level and semester (core, required,
  elective), required credit units and semester unit limits. Publishing a curriculum version
  freezes it; changes become a new version through approval.
- **Course offerings**: generated per semester from published curricula; assign lecturers; publish.

## 4. Admissions (Registry)

- **Admissions configuration**: admission categories (UTME, direct entry and so on), document types,
  clearance offices mapped to org units, matriculation number formats (per programme or category), letter wording.
- **Admission exercises**: per session and category, with programmes, capacity, entry rules,
  application and acceptance fees, and required documents.
- Approval chains for admission lists are set under **Approval chains** (see section 1).

## 5. Fees (Bursary)

- **Fee items and gateways**: fee items, payment gateways and their state ("not configured" until
  keys are set on the server). Bank payments are always available and verified by a second officer.
- **Fee schedules**: per session, lines with amounts and conditions (new or returning, programme,
  level), instalments and late charges. A schedule needs the Bursar's approval before it bills.

## 6. Registration (Academic Planning)

- **Registration policies**: credit limits per level, whether prerequisites need a pass, carry-over
  rules, fees required before registering, and the approval chain (course adviser, HOD).
- Open course registration on the session's process state and set the semester window.

## 7. Results and examinations (Academic Planning and Registry)

- **Results configuration**: grading scales (grade bands and points), assessment schemes (for
  example tests 30, exam 70), result policies per programme (standing thresholds) and the approval
  chain for result sheets (department, college board, senate).
- **Examination timetable**: venues with capacity, then papers per offering. Clashes for shared
  students, venues and invigilators are refused.

## 8. Graduation and alumni (Academic Planning and Registry)

- **Graduation configuration**:
  - *Graduation requirements*: one default policy and optional policies per programme, each with
    the degree class scheme, minimum CGPA, minimum number of semesters, and whether fees must be
    cleared. Every policy also requires the curriculum's credit units and compulsory courses, no
    outstanding failures or incomplete results, and approved results for every registered course.
  - *Degree classes*: schemes of classes with minimum CGPA (for example First Class 4.50). A scheme
    used by an award is frozen; create a new scheme for changes.
  - *Clearance offices*: offices that clear graduands. Each is one office, or "the student's
    department" or "the student's faculty", resolved per student. Changes apply to students
    nominated afterwards.
  - *Number formats*: award, certificate and alumni numbers from the tokens `{YEAR}`, `{SESSION}`,
    `{PROG}` (not for alumni) and one `{SEQ:n}`. The running number restarts for each distinct
    prefix. Numbers already issued never change.
- The graduating list approval chain (faculty board, then senate) is under **Approval chains**.

## 9. HR (HR)

- Staff records with appointment details; employment events (promotion, transfer, leave, exit)
  go through the HR manager's approval and change the record only when approved.

## 10. Before opening to users

Run the checks in `docs/DEPLOYMENT.md` ("Checks before go-live"), then try each journey with a
test account in a copy of production: apply, admit, pay, register, enter and approve results,
nominate a graduand. Remove test accounts afterwards.
