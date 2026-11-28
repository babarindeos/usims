<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Results (PRD Part 13): configurable grading and assessment, score sheets, the academic record and amendments. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grading_scales', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('grade_bands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grading_scale_id')->constrained('grading_scales')->cascadeOnDelete();
            $table->string('grade', 5);
            $table->decimal('min_score', 5, 2);
            $table->decimal('max_score', 5, 2);
            $table->decimal('point', 4, 2);
            $table->boolean('passed');
            $table->string('remark', 60)->nullable();
            $table->unique(['grading_scale_id', 'grade']);
        });
        Schema::create('assessment_schemes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('assessment_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_scheme_id')->constrained('assessment_schemes')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name', 80);
            $table->decimal('max_score', 5, 2);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unique(['assessment_scheme_id', 'code']);
        });
        // Which scale, scheme and progression thresholds apply; the programme's policy wins over the default.
        Schema::create('result_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('programme_id')->nullable()->constrained('programmes');
            $table->foreignId('grading_scale_id')->constrained('grading_scales');
            $table->foreignId('assessment_scheme_id')->constrained('assessment_schemes');
            $table->decimal('probation_below', 4, 2)->nullable(); // CGPA below this: probation
            $table->decimal('withdrawal_below', 4, 2)->nullable(); // CGPA below this: advised to withdraw
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX result_policies_scope ON result_policies (coalesce(programme_id, 0)) WHERE active');

        // One score sheet per course offering, moving through the configured approval chain.
        Schema::create('result_sheets', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('course_offering_id')->unique()->constrained('course_offerings');
            $table->foreignId('grading_scale_id')->constrained('grading_scales');
            $table->foreignId('assessment_scheme_id')->constrained('assessment_schemes');
            $table->string('status', 20)->default('draft'); // draft, in_review, returned, approved, published
            $table->foreignId('submitted_by')->nullable()->constrained('users');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['status']);
        });
        Schema::create('result_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('result_sheet_id')->constrained('result_sheets');
            $table->foreignId('student_id')->constrained('students');
            $table->foreignId('course_registration_item_id')->constrained('course_registration_items');
            $table->jsonb('scores')->nullable(); // component code => score
            $table->string('remark', 20)->nullable(); // absent, incomplete
            $table->decimal('total', 5, 2)->nullable();
            $table->string('grade', 5)->nullable();
            $table->decimal('point', 4, 2)->nullable();
            $table->boolean('passed')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['result_sheet_id', 'student_id']);
        });

        // The academic record: one row per result version. New versions supersede, nothing is overwritten.
        Schema::create('student_results', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('student_id')->constrained('students');
            $table->foreignId('course_id')->constrained('courses');
            $table->foreignId('course_offering_id')->constrained('course_offerings');
            $table->foreignId('result_sheet_id')->constrained('result_sheets');
            $table->foreignId('academic_session_id')->constrained('academic_sessions');
            $table->foreignId('semester_id')->constrained('semesters');
            $table->unsignedSmallInteger('level');
            $table->unsignedSmallInteger('credit_units');
            $table->jsonb('scores')->nullable();
            $table->string('remark', 20)->nullable();
            $table->decimal('total', 5, 2)->nullable();
            $table->string('grade', 5);
            $table->decimal('point', 4, 2);
            $table->boolean('passed')->nullable(); // null: incomplete, not counted
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignId('supersedes_id')->nullable()->constrained('student_results');
            $table->timestamp('superseded_at')->nullable();
            $table->unsignedBigInteger('amendment_id')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['student_id', 'course_offering_id', 'version']);
            $table->index(['student_id', 'superseded_at']);
        });
        Schema::create('result_amendments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('student_result_id')->constrained('student_results');
            $table->jsonb('scores')->nullable();
            $table->string('remark', 20)->nullable();
            $table->text('reason');
            $table->string('status', 20)->default('in_review'); // in_review, returned, applied, rejected
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('new_result_id')->nullable()->constrained('student_results');
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION result_entries_locked() RETURNS trigger AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM result_sheets WHERE id = OLD.result_sheet_id AND status NOT IN ('draft', 'returned')) THEN
                    RAISE EXCEPTION 'scores on a submitted result sheet cannot be changed';
                END IF;
                RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER result_entries_guard BEFORE UPDATE OR DELETE ON result_entries
                FOR EACH ROW EXECUTE FUNCTION result_entries_locked();

            CREATE OR REPLACE FUNCTION student_results_append_only() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'student_results are never deleted';
                END IF;
                IF (to_jsonb(NEW) - 'superseded_at' - 'published_at') IS DISTINCT FROM (to_jsonb(OLD) - 'superseded_at' - 'published_at')
                    OR (OLD.superseded_at IS NOT NULL AND NEW.superseded_at IS DISTINCT FROM OLD.superseded_at)
                    OR (OLD.published_at IS NOT NULL AND NEW.published_at IS DISTINCT FROM OLD.published_at) THEN
                    RAISE EXCEPTION 'approved results are amended by a new version, not edited';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER student_results_guard BEFORE UPDATE OR DELETE ON student_results
                FOR EACH ROW EXECUTE FUNCTION student_results_append_only();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS result_entries_guard ON result_entries; DROP FUNCTION IF EXISTS result_entries_locked();
            DROP TRIGGER IF EXISTS student_results_guard ON student_results; DROP FUNCTION IF EXISTS student_results_append_only();');
        foreach (['result_amendments', 'student_results', 'result_entries', 'result_sheets', 'result_policies', 'assessment_components', 'assessment_schemes', 'grade_bands', 'grading_scales'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
