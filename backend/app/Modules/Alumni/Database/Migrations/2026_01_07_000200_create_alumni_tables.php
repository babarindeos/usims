<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Alumni (PRD 14.4): the relationship a graduate keeps with the university. The student record is never removed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alumni', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('person_id')->constrained('persons');
            $table->foreignId('student_id')->unique()->constrained('students');
            $table->string('alumni_no', 40)->unique();
            $table->foreignId('graduation_session_id')->constrained('academic_sessions');
            $table->foreignId('programme_id')->constrained('programmes');
            $table->foreignId('faculty_id')->nullable()->constrained('org_units');
            $table->string('award', 120);
            $table->string('degree_class', 80)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('country', 80)->nullable();
            $table->string('employer')->nullable();
            $table->string('occupation')->nullable();
            $table->boolean('association_member')->default(false);
            $table->string('association_chapter', 120)->nullable();
            $table->date('association_joined_on')->nullable();
            $table->boolean('consents_to_contact')->default(true);
            $table->timestamps();
        });
        Schema::create('alumni_engagements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alumnus_id')->constrained('alumni');
            $table->string('kind', 30); // event, mentoring, donation_pledge, survey, career_update, other
            $table->string('title');
            $table->date('occurred_on');
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alumni_engagements');
        Schema::dropIfExists('alumni');
    }
};
