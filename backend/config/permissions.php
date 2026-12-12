<?php

/*
| Permission catalogue and default roles. Permissions are synced into the database by
| PermissionSeeder; roles listed here are created if missing, and institutions edit them
| from the admin screens afterwards. Later modules append their own permissions here.
*/

return [
    'permissions' => [
        // Identity and access
        'users.view' => ['identity', 'View user accounts'],
        'users.manage' => ['identity', 'Create and update user accounts', true],
        'roles.manage' => ['identity', 'Create and edit roles and their permissions', true],
        'grants.manage' => ['identity', 'Grant and revoke roles within a scope', true],
        'persons.view' => ['identity', 'View person master records', true],
        'persons.manage' => ['identity', 'Create and correct person master records', true],
        // Institution
        'org_units.manage' => ['institution', 'Manage the organisational structure'],
        'sessions.manage' => ['institution', 'Create academic sessions and semesters, open and close processes'],
        'calendar.manage' => ['institution', 'Manage academic calendar events'],
        'settings.manage' => ['institution', 'Manage institution settings and branding'],
        // Oversight
        'audit.view' => ['audit', 'View audit trails', true],
        'workflows.manage' => ['workflow', 'Configure approval workflows'],
        'notifications.manage' => ['notifications', 'Manage notification templates'],
        // Academic setup (M2)
        'academic_config.manage' => ['programmes', 'Manage award types, study modes and programme categories'],
        'programmes.manage' => ['programmes', 'Create and update programmes'],
        'courses.manage' => ['curriculum', 'Create and update courses and their prerequisites'],
        'curricula.view' => ['curriculum', 'View curriculum versions'],
        'curricula.manage' => ['curriculum', 'Draft curriculum versions and submit them for approval'],
        'curricula.endorse' => ['curriculum', 'Endorse curriculum versions at department or faculty level'],
        'curricula.approve' => ['curriculum', 'Give final approval to curriculum versions'],
        'curricula.publish' => ['curriculum', 'Publish and retire approved curriculum versions'],
        'offerings.view' => ['offerings', 'View course offerings'],
        'offerings.manage' => ['offerings', 'Create, generate, publish and cancel course offerings'],
        'offerings.allocate' => ['offerings', 'Allocate and end staff assignments on course offerings'],
        'staff.view' => ['staff', 'View staff records'],
        'staff.manage' => ['staff', 'Create and update staff records', true],
        // Admissions to matriculation (M3)
        'applications.apply' => ['admissions', 'Apply for admission (applicant portal)'],
        'admissions.configure' => ['admissions', 'Configure admission lists, exercises, clearance units, matric formats and letters'],
        'admissions.view' => ['admissions', 'View applications for programmes in scope', true],
        'admissions.process' => ['admissions', 'Screen, recommend, hold or reject applications and verify documents', true],
        'admissions.change_programme' => ['admissions', 'Move an applicant to another programme', true],
        'admissions.lists' => ['admissions', 'Prepare admission lists and submit them for approval'],
        'admissions.recommend' => ['admissions', 'Recommend admission lists (committee stage)'],
        'admissions.approve' => ['admissions', 'Give final approval to admission lists'],
        'admission_payments.verify' => ['admissions', 'Verify application and acceptance fee payments', true],
        'clearance.review' => ['admissions', 'Review clearance items for a unit'],
        'students.view' => ['registry', 'View student records', true],
        'students.manage' => ['registry', 'Change student status', true],
        'students.matriculate' => ['registry', 'Matriculate cleared candidates and issue matric numbers', true],
        // Fees and payments (M4)
        'fees.view' => ['finance', 'View fee configuration and schedules'],
        'fees.configure' => ['finance', 'Configure fee categories, items and draft fee schedules'],
        'fees.approve' => ['finance', 'Approve and retire fee schedules'],
        'fees.pay' => ['finance', 'See and pay one\'s own invoices'],
        'invoices.view' => ['finance', 'View invoices and student accounts', true],
        'invoices.manage' => ['finance', 'Generate and cancel invoices, request waivers and scholarships', true],
        'adjustments.approve' => ['finance', 'Approve waivers, scholarships, discounts and sponsorships'],
        'payments.view' => ['finance', 'View payment transactions', true],
        'payments.verify' => ['finance', 'Verify bank payments and requery gateway payments', true],
        'refunds.request' => ['finance', 'Request refunds', true],
        'refunds.approve' => ['finance', 'Approve refunds'],
        'refunds.process' => ['finance', 'Record approved refunds as paid out', true],
        'reconciliation.manage' => ['finance', 'Import settlement reports and reconcile payments'],
        'gateways.manage' => ['finance', 'Enable or disable payment gateways'],
        'finance.reports' => ['finance', 'View the Bursary dashboard and financial reports'],
        // Course registration and LMS (M5)
        'registration.register' => ['registration', 'Register for one\'s own courses and request add/drop'],
        'registration.view' => ['registration', 'View course registrations of students in scope', true],
        'registration.advise' => ['registration', 'Review course registrations as course adviser'],
        'registration.approve' => ['registration', 'Approve course registrations and add/drop (HOD stage)'],
        'registration.override' => ['registration', 'Grant credit-load exceptions'],
        'registration.configure' => ['registration', 'Edit registration policies (credit limits, fee condition)'],
        'integrations.view' => ['integrations', 'View the Moodle integration dashboard'],
        'integrations.manage' => ['integrations', 'Retry Moodle synchronisation and change LMS settings'],
        // Examinations and results (M6)
        'exams.view' => ['exams', 'View the examination timetable and attendance lists'],
        'exams.manage' => ['exams', 'Manage examination venues, timetable and invigilators'],
        'results.own' => ['results', 'See one\'s own published results and examination timetable'],
        'results.enter' => ['results', 'Enter scores for courses one is assigned to teach or examine'],
        'results.view' => ['results', 'View result sheets and academic records in scope', true],
        'results.review' => ['results', 'Review submitted results (department stage)'],
        'results.endorse' => ['results', 'Endorse results (faculty board stage)'],
        'results.approve' => ['results', 'Give final approval to results and amendments'],
        'results.publish' => ['results', 'Publish approved results to students', true],
        'results.amend' => ['results', 'Request an amendment of an approved result', true],
        'results.configure' => ['results', 'Configure grading scales, assessment schemes and result policies'],
        // Human resources (M6)
        'staff.events' => ['staff', 'Record employment events (promotion, transfer, leave, exit ...)', true],
        'staff.approve_events' => ['staff', 'Approve employment events'],
        // Graduation and alumni (M7)
        'graduation.view' => ['graduation', 'View graduation candidates, lists and awards'],
        'graduation.manage' => ['graduation', 'Nominate graduands and prepare graduating lists'],
        'graduation.clear' => ['graduation', 'Clear graduands for an office (scoped to the office)'],
        'graduation.endorse' => ['graduation', 'Endorse graduating lists (faculty board)'],
        'graduation.approve' => ['graduation', 'Approve graduating lists (senate)', true],
        'graduation.certify' => ['graduation', 'Record certificate numbers for degree awards', true],
        'graduation.configure' => ['graduation', 'Configure degree classes, graduation requirements and clearance units'],
        'transcripts.issue' => ['graduation', 'Issue and revoke official transcripts', true],
        'alumni.view' => ['alumni', 'View the alumni directory'],
        'alumni.manage' => ['alumni', 'Update alumni records and record engagement'],
        'alumni.own' => ['alumni', 'View and update one\'s own alumni record'],
        // Reporting (M7)
        'reports.view' => ['reporting', 'View dashboards and reports within one\'s scope'],
        'reports.export' => ['reporting', 'Export reports to CSV and Excel', true],
    ],

    // Default roles: code => [name, workspace, permissions]. Approval permissions arrive with their modules.
    'roles' => [
        'system_admin' => ['System Administrator', 'ict', [
            'users.view', 'users.manage', 'roles.manage', 'grants.manage', 'persons.view',
            'org_units.manage', 'settings.manage', 'audit.view', 'workflows.manage', 'notifications.manage',
            'staff.view', 'staff.manage', 'integrations.view', 'integrations.manage',
        ]],
        'registry_officer' => ['Registry Officer', 'registry', [
            'persons.view', 'persons.manage', 'users.view', 'staff.view', 'admissions.configure', 'admissions.view',
            'admissions.process', 'admissions.change_programme', 'admissions.lists', 'students.view', 'students.manage', 'students.matriculate',
            'registration.view', 'registration.override', 'results.view',
            'graduation.view', 'graduation.manage', 'graduation.certify', 'transcripts.issue', 'alumni.view', 'reports.view', 'reports.export',
        ]],
        'academic_planning_officer' => ['Academic Planning Officer', 'academic_planning', [
            'sessions.manage', 'calendar.manage', 'org_units.manage', 'academic_config.manage',
            'programmes.manage', 'courses.manage', 'curricula.view', 'curricula.approve', 'curricula.publish',
            'offerings.view', 'offerings.manage', 'staff.view', 'registration.view', 'registration.configure', 'registration.override', 'integrations.view',
            'exams.view', 'exams.manage', 'results.view', 'results.publish', 'results.configure', 'graduation.view', 'graduation.configure', 'reports.view', 'reports.export',
        ]],
        'bursary_officer' => ['Bursary Officer', 'bursary', [
            'admission_payments.verify', 'admissions.view', 'fees.view', 'fees.configure', 'invoices.view', 'invoices.manage',
            'payments.view', 'payments.verify', 'refunds.request', 'refunds.process', 'reconciliation.manage', 'finance.reports', 'students.view', 'reports.view',
        ]],
        'bursar' => ['Bursar', 'bursary', [
            'fees.view', 'fees.approve', 'adjustments.approve', 'refunds.approve', 'gateways.manage', 'invoices.view', 'payments.view',
            'payments.verify', 'finance.reports', 'students.view', 'reports.view', 'reports.export',
        ]],
        'faculty_officer' => ['Faculty Officer', 'faculty', ['users.view', 'curricula.view', 'curricula.endorse', 'offerings.view', 'staff.view', 'admissions.view', 'students.view', 'registration.view', 'exams.view', 'results.view', 'results.endorse', 'graduation.view', 'graduation.manage', 'graduation.clear', 'graduation.endorse', 'alumni.view', 'reports.view']],
        'department_officer' => ['Department Officer', 'department', [
            'users.view', 'courses.manage', 'curricula.view', 'curricula.manage',
            'offerings.view', 'offerings.manage', 'offerings.allocate', 'staff.view', 'admissions.view', 'students.view', 'registration.view', 'exams.view', 'results.view', 'graduation.view', 'graduation.clear', 'reports.view',
        ]],
        'head_of_department' => ['Head of Department', 'department', [
            'curricula.view', 'curricula.endorse', 'offerings.view', 'offerings.allocate', 'staff.view', 'students.view', 'registration.view', 'registration.approve',
            'exams.view', 'results.view', 'results.review', 'results.amend', 'graduation.view', 'graduation.clear', 'reports.view',
        ]],
        'course_adviser' => ['Course Adviser', 'department', ['students.view', 'registration.view', 'registration.advise', 'results.view']],
        'lecturer' => ['Lecturer', 'lecturer', ['offerings.view', 'results.enter']],
        'student_affairs_officer' => ['Student Affairs Officer', 'student_affairs', ['students.view']],
        'alumni_officer' => ['Alumni Relations Officer', 'alumni', ['alumni.view', 'alumni.manage', 'reports.view']],
        'management' => ['Management', 'management', ['audit.view', 'curricula.view', 'offerings.view', 'admissions.view', 'admissions.approve', 'students.view', 'registration.view', 'integrations.view', 'results.view', 'results.approve', 'graduation.view', 'graduation.approve', 'alumni.view', 'reports.view', 'reports.export', 'staff.view']],
        'admissions_committee' => ['Admissions Committee', 'registry', ['admissions.view', 'admissions.recommend']],
        'clearance_officer' => ['Clearance Officer', 'clearance', ['clearance.review', 'students.view', 'graduation.clear']],
        'applicant' => ['Applicant', 'applicant', ['applications.apply', 'fees.pay']],
        'student' => ['Student', 'student', ['fees.pay', 'registration.register', 'results.own']],
        'alumnus' => ['Alumnus', 'alumni', ['alumni.own', 'results.own']],
        'hr_officer' => ['HR Officer', 'hr', ['persons.view', 'persons.manage', 'users.view', 'staff.view', 'staff.manage', 'staff.events']],
        'hr_manager' => ['HR Manager', 'hr', ['persons.view', 'staff.view', 'staff.approve_events', 'audit.view', 'reports.view']],
    ],
];
