<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Graduation (PRD Part 14): configurable requirements and degree classes, clearance by units,
 * graduating lists approved by senate, and the degree awards they produce. Awards and transcript
 * issues are permanent records: database triggers refuse to rewrite them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('degree_class_schemes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('degree_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('degree_class_scheme_id')->constrained('degree_class_schemes');
            $table->string('name', 80);
            $table->decimal('min_cgpa', 4, 2);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unique(['degree_class_scheme_id', 'name']);
        });
        Schema::create('graduation_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('programme_id')->nullable()->constrained('programmes');
            $table->foreignId('degree_class_scheme_id')->constrained('degree_class_schemes');
            $table->decimal('min_cgpa', 4, 2)->nullable();
            $table->unsignedSmallInteger('min_semesters')->nullable(); // minimum semesters with approved results
            $table->boolean('require_fees_cleared')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX graduation_policies_one_active ON graduation_policies (COALESCE(programme_id, 0)) WHERE active');

        // Units that clear a graduating student; "department" and "faculty" resolve from the programme.
        Schema::create('graduation_clearance_units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->string('target', 20)->default('fixed'); // fixed, department, faculty
            $table->foreignId('org_unit_id')->nullable()->constrained('org_units');
            $table->text('instructions')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('graduation_lists', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('academic_session_id')->constrained('academic_sessions');
            $table->foreignId('org_unit_id')->nullable()->constrained('org_units'); // faculty, or null for the whole university
            $table->string('title');
            $table->string('status', 20)->default('draft'); // draft, in_review, returned, approved, rejected
            $table->date('award_date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('graduation_candidates', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('student_id')->constrained('students');
            $table->foreignId('academic_session_id')->constrained('academic_sessions');
            $table->foreignId('graduation_list_id')->nullable()->constrained('graduation_lists');
            $table->string('status', 20)->default('clearance'); // clearance, cleared, listed, awarded, withdrawn
            $table->decimal('cgpa', 4, 2)->nullable();
            $table->string('degree_class', 80)->nullable();
            $table->unsignedSmallInteger('units_earned')->default(0);
            $table->jsonb('eligibility')->nullable(); // the checks as they stood when nominated
            $table->foreignId('nominated_by')->nullable()->constrained('users');
            $table->string('withdrawn_reason', 500)->nullable();
            $table->timestamps();
            $table->index('status');
        });
        DB::statement("CREATE UNIQUE INDEX graduation_candidates_one_live ON graduation_candidates (student_id) WHERE status <> 'withdrawn'");

        Schema::create('graduation_clearances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('graduation_candidate_id')->constrained('graduation_candidates');
            $table->foreignId('graduation_clearance_unit_id')->constrained('graduation_clearance_units');
            $table->foreignId('org_unit_id')->nullable()->constrained('org_units');
            $table->string('status', 20)->default('pending'); // pending, cleared, refused
            $table->string('remarks', 1000)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['graduation_candidate_id', 'graduation_clearance_unit_id']);
            $table->index(['org_unit_id', 'status']);
        });
        Schema::create('graduation_clearance_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('graduation_clearance_id')->constrained('graduation_clearances');
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('remarks', 1000)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('degree_awards', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('graduation_candidate_id')->unique()->constrained('graduation_candidates');
            $table->foreignId('student_id')->constrained('students');
            $table->foreignId('programme_id')->constrained('programmes');
            $table->foreignId('academic_session_id')->constrained('academic_sessions');
            $table->foreignId('graduation_list_id')->constrained('graduation_lists');
            $table->string('award_no', 40)->unique();
            $table->string('award', 120); // e.g. Bachelor of Science
            $table->string('programme_name');
            $table->string('degree_class', 80)->nullable();
            $table->foreignId('degree_class_scheme_id')->nullable()->constrained('degree_class_schemes');
            $table->decimal('cgpa', 4, 2)->nullable();
            $table->date('awarded_on');
            $table->string('certificate_no', 40)->nullable()->unique();
            $table->timestamp('certificate_issued_at')->nullable();
            $table->foreignId('certificate_issued_by')->nullable()->constrained('users');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('transcript_issues', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('student_id')->constrained('students');
            $table->string('verification_code', 20)->unique();
            $table->string('purpose', 255)->nullable();
            $table->string('recipient', 255)->nullable();
            $table->jsonb('snapshot'); // the record exactly as issued
            $table->foreignId('issued_by')->nullable()->constrained('users');
            $table->timestamp('issued_at')->useCurrent();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason', 500)->nullable();
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION degree_awards_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Degree awards cannot be deleted'; END IF;
                IF (to_jsonb(NEW) - 'certificate_no' - 'certificate_issued_at' - 'certificate_issued_by')
                    IS DISTINCT FROM (to_jsonb(OLD) - 'certificate_no' - 'certificate_issued_at' - 'certificate_issued_by')
                    OR (OLD.certificate_no IS NOT NULL AND NEW.certificate_no IS DISTINCT FROM OLD.certificate_no) THEN
                    RAISE EXCEPTION 'A degree award is permanent; only the certificate may be recorded, once';
                END IF;
                RETURN NEW;
            END $$ LANGUAGE plpgsql;
            CREATE TRIGGER degree_awards_guard BEFORE UPDATE OR DELETE ON degree_awards FOR EACH ROW EXECUTE FUNCTION degree_awards_guard();

            CREATE OR REPLACE FUNCTION transcript_issues_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Issued transcripts cannot be deleted'; END IF;
                IF (to_jsonb(NEW) - 'revoked_at' - 'revoked_reason') IS DISTINCT FROM (to_jsonb(OLD) - 'revoked_at' - 'revoked_reason')
                    OR OLD.revoked_at IS NOT NULL THEN
                    RAISE EXCEPTION 'An issued transcript is permanent; it can only be revoked, once';
                END IF;
                RETURN NEW;
            END $$ LANGUAGE plpgsql;
            CREATE TRIGGER transcript_issues_guard BEFORE UPDATE OR DELETE ON transcript_issues FOR EACH ROW EXECUTE FUNCTION transcript_issues_guard();

            CREATE OR REPLACE FUNCTION graduation_clearance_actions_guard() RETURNS trigger AS $$
            BEGIN RAISE EXCEPTION 'Clearance history is append-only'; END $$ LANGUAGE plpgsql;
            CREATE TRIGGER graduation_clearance_actions_guard BEFORE UPDATE OR DELETE ON graduation_clearance_actions FOR EACH ROW EXECUTE FUNCTION graduation_clearance_actions_guard();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS degree_awards_guard ON degree_awards; DROP FUNCTION IF EXISTS degree_awards_guard();
            DROP TRIGGER IF EXISTS transcript_issues_guard ON transcript_issues; DROP FUNCTION IF EXISTS transcript_issues_guard();
            DROP TRIGGER IF EXISTS graduation_clearance_actions_guard ON graduation_clearance_actions; DROP FUNCTION IF EXISTS graduation_clearance_actions_guard();');
        foreach (['transcript_issues', 'degree_awards', 'graduation_clearance_actions', 'graduation_clearances', 'graduation_candidates', 'graduation_lists', 'graduation_clearance_units', 'graduation_policies', 'degree_classes', 'degree_class_schemes'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
