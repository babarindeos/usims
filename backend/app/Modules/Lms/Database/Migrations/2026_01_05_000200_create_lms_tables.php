<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Permanent mapping of USIMS people to Moodle users (PRD 12.4). external_id is the stable
        // USIMS identifier (student number or staff number), never a name.
        Schema::create('lms_user_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('persons');
            $table->string('kind', 10); // student, staff
            $table->string('external_id', 40)->unique();
            $table->string('username', 100);
            $table->unsignedBigInteger('moodle_user_id')->nullable()->unique();
            $table->boolean('suspended')->default(false);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['person_id', 'kind']);
        });

        // One Moodle course per course offering (PRD 12.6); the Moodle idnumber is the offering uuid.
        Schema::create('lms_course_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_offering_id')->unique()->constrained('course_offerings');
            $table->string('shortname', 100);
            $table->unsignedBigInteger('moodle_course_id')->nullable()->unique();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        // What USIMS has told Moodle about each person on each course.
        Schema::create('lms_enrolments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_offering_id')->constrained('course_offerings');
            $table->foreignId('person_id')->constrained('persons');
            $table->string('role', 30); // Moodle role shortname: student, editingteacher, teacher
            $table->string('state', 20); // active, suspended, removed
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['course_offering_id', 'person_id', 'role']);
        });

        // Outbox of integration work (PRD 12.12). Rows are processed by queued jobs and a sweeper,
        // retried with exponential backoff, and never deleted.
        Schema::create('lms_sync_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('type', 40); // user.provision, user.suspend, course.upsert, enrol, unenrol
            $table->string('summary');
            $table->json('payload');
            $table->string('status', 20)->default('pending'); // pending, processing, succeeded, failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->text('last_error')->nullable();
            $table->json('result')->nullable();
            $table->timestamp('succeeded_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        foreach (['lms_sync_events', 'lms_enrolments', 'lms_course_maps', 'lms_user_maps'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
