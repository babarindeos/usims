<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Examination timetable (PRD 13.1): venues, one paper per offering, invigilators. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_venues', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->unsignedInteger('capacity');
            $table->foreignId('org_unit_id')->nullable()->constrained('org_units');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('exam_papers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('semester_id')->constrained('semesters');
            $table->foreignId('course_offering_id')->unique()->constrained('course_offerings');
            $table->foreignId('exam_venue_id')->constrained('exam_venues');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 20)->default('draft'); // draft, published
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->index(['semester_id', 'starts_at']);
        });
        Schema::create('exam_invigilators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_paper_id')->constrained('exam_papers')->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff');
            $table->string('role', 20)->default('invigilator'); // chief, invigilator
            $table->timestamps();
            $table->unique(['exam_paper_id', 'staff_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_invigilators');
        Schema::dropIfExists('exam_papers');
        Schema::dropIfExists('exam_venues');
    }
};
