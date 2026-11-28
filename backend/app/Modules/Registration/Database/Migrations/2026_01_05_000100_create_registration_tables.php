<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Registration rules (PRD 11.2, 11.4). The most specific active row wins: programme and level,
        // then programme, then level, then the default (both empty). Empty limits fall back to the curriculum.
        Schema::create('registration_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('programme_id')->nullable()->constrained('programmes');
            $table->unsignedSmallInteger('level')->nullable();
            $table->unsignedTinyInteger('min_units')->nullable();
            $table->unsignedTinyInteger('max_units')->nullable();
            $table->string('fee_requirement', 20)->default('first_installment'); // none, first_installment, full
            $table->boolean('require_curriculum')->default(true);
            $table->boolean('include_outstanding')->default(true); // offer lower-level courses not yet taken
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX registration_policies_scope ON registration_policies (coalesce(programme_id, 0), coalesce(level, 0)) WHERE active');

        // One registration per student per semester, the official academic enrolment (PRD 11.1).
        Schema::create('course_registrations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('student_id')->constrained('students');
            $table->foreignId('semester_id')->constrained('semesters');
            $table->foreignId('academic_session_id')->constrained('academic_sessions');
            $table->unsignedSmallInteger('level');
            $table->foreignId('curriculum_version_id')->nullable()->constrained('curriculum_versions');
            $table->string('status', 20)->default('draft'); // draft, in_review, returned, approved, rejected
            $table->unsignedSmallInteger('min_units')->nullable(); // limits in force when submitted
            $table->unsignedSmallInteger('max_units')->nullable();
            $table->string('exception_reason')->nullable(); // an authorised credit-load exception
            $table->foreignId('exception_by')->nullable()->constrained('users');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'semester_id']);
            $table->index(['semester_id', 'status']);
        });

        // Add/drop requests against an approved registration (PRD 11.6).
        Schema::create('registration_changes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('course_registration_id')->constrained('course_registrations');
            $table->json('add_offering_ids');
            $table->json('drop_item_ids');
            $table->text('reason');
            $table->string('status', 20)->default('in_review'); // in_review, returned, applied, rejected, cancelled
            $table->foreignId('requested_by')->constrained('users');
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
        });

        // Courses on a registration. Dropped rows stay (status dropped, dropped_at) so history is kept.
        Schema::create('course_registration_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_registration_id')->constrained('course_registrations');
            $table->foreignId('course_offering_id')->constrained('course_offerings');
            $table->foreignId('course_id')->constrained('courses');
            $table->unsignedTinyInteger('credit_units');
            $table->string('category', 30); // core, elective, required_elective, general_studies, outstanding, other
            $table->string('status', 20)->default('selected'); // selected, registered, dropped
            $table->foreignId('added_by_change_id')->nullable()->constrained('registration_changes');
            $table->foreignId('dropped_by_change_id')->nullable()->constrained('registration_changes');
            $table->timestamp('registered_at')->nullable();
            $table->timestamp('dropped_at')->nullable();
            $table->timestamps();
            $table->index(['course_offering_id', 'status']);
        });
        DB::statement("CREATE UNIQUE INDEX registration_items_one_live ON course_registration_items (course_registration_id, course_id) WHERE status <> 'dropped'");

        // Every step of a registration, append-only.
        Schema::create('course_registration_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_registration_id')->constrained('course_registrations');
            $table->string('action', 40); // submitted, approved, returned, rejected, exception, change_requested, change_applied, change_rejected
            $table->json('detail')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestamp('created_at')->useCurrent();
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION registration_history_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'course_registration_history is append-only';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER registration_history_no_change BEFORE UPDATE OR DELETE ON course_registration_history
                FOR EACH ROW EXECUTE FUNCTION registration_history_append_only();
            CREATE OR REPLACE FUNCTION registration_items_no_delete() RETURNS trigger AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM course_registrations WHERE id = OLD.course_registration_id AND status NOT IN ('draft', 'returned')) THEN
                    RAISE EXCEPTION 'courses on a submitted registration are dropped, not deleted';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER registration_items_guard BEFORE DELETE ON course_registration_items
                FOR EACH ROW EXECUTE FUNCTION registration_items_no_delete();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS registration_history_no_change ON course_registration_history; DROP FUNCTION IF EXISTS registration_history_append_only();
            DROP TRIGGER IF EXISTS registration_items_guard ON course_registration_items; DROP FUNCTION IF EXISTS registration_items_no_delete();');
        foreach (['course_registration_history', 'course_registration_items', 'registration_changes', 'course_registrations', 'registration_policies'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
