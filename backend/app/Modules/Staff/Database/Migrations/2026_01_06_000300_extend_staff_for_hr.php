<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Staff Information Management (PRD Part 15): employment details, qualifications and lifecycle events. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->string('appointment_no', 40)->nullable()->unique();
            $table->date('appointment_date')->nullable();
            $table->string('employment_type', 20)->default('permanent'); // permanent, contract, temporary, visiting, part_time
            $table->string('cadre', 60)->nullable();
            $table->string('grade_level', 20)->nullable();
            $table->unsignedSmallInteger('step')->nullable();
            $table->string('position', 120)->nullable();
            $table->foreignId('reporting_officer_id')->nullable()->constrained('staff');
            $table->date('confirmed_on')->nullable();
            $table->date('exited_on')->nullable();
            $table->string('exit_reason', 30)->nullable();
        });
        Schema::create('staff_qualifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff');
            $table->string('kind', 20); // qualification, certification, membership, publication
            $table->string('title');
            $table->string('institution')->nullable();
            $table->string('field')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->timestamps();
        });
        // Every employment event, recorded, approved and applied; never edited once applied.
        Schema::create('staff_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('staff_id')->constrained('staff');
            $table->string('type', 30);
            $table->date('effective_on');
            $table->jsonb('details')->nullable();
            $table->jsonb('before')->nullable(); // the fields as they were when applied
            $table->text('reason');
            $table->string('status', 20)->default('in_review'); // in_review, returned, applied, rejected
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
            $table->index(['staff_id', 'effective_on']);
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION staff_events_frozen() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' OR OLD.status IN ('applied', 'rejected') THEN
                    RAISE EXCEPTION 'decided staff events are part of the employment history and cannot change';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER staff_events_guard BEFORE UPDATE OR DELETE ON staff_events
                FOR EACH ROW EXECUTE FUNCTION staff_events_frozen();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS staff_events_guard ON staff_events; DROP FUNCTION IF EXISTS staff_events_frozen();');
        Schema::dropIfExists('staff_events');
        Schema::dropIfExists('staff_qualifications');
        Schema::table('staff', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reporting_officer_id');
            $table->dropColumn(['appointment_no', 'appointment_date', 'employment_type', 'cadre', 'grade_level', 'step', 'position', 'confirmed_on', 'exited_on', 'exit_reason']);
        });
    }
};
