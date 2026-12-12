<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Fee categories, items and versioned fee schedules (PRD 10.2, 10.3). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('fee_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->foreignId('fee_category_id')->constrained('fee_categories');
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('fee_schedules', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('academic_session_id')->constrained('academic_sessions');
            $table->string('name');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('based_on_id')->nullable()->constrained('fee_schedules');
            $table->string('status', 20)->default('draft'); // draft, in_review, returned, approved, rejected, retired
            $table->date('due_on')->nullable();
            $table->decimal('late_fee_amount', 14, 2)->default(0);
            $table->date('late_fee_after')->nullable();
            $table->json('installments')->nullable(); // [{label, percent}]
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('retired_at')->nullable();
            $table->string('retire_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['academic_session_id', 'status']);
        });

        Schema::create('fee_schedule_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_schedule_id')->constrained('fee_schedules')->cascadeOnDelete();
            $table->foreignId('fee_item_id')->constrained('fee_items');
            $table->decimal('amount', 14, 2);
            $table->boolean('mandatory')->default(true);
            // Who the line applies to: programmes, org_units, levels, admission_categories, study_modes (lists), residency, entry.
            $table->json('conditions')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // A schedule's lines change only while it is a draft or returned; approved schedules are fixed.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION fee_schedule_lines_guard() RETURNS trigger AS $$
            DECLARE s text;
            BEGIN
                SELECT status INTO s FROM fee_schedules WHERE id = COALESCE(NEW.fee_schedule_id, OLD.fee_schedule_id);
                IF s IS NOT NULL AND s NOT IN ('draft', 'returned') THEN
                    RAISE EXCEPTION 'fee schedule is %, its lines cannot change', s;
                END IF;
                RETURN COALESCE(NEW, OLD);
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER fee_schedule_lines_locked BEFORE INSERT OR UPDATE OR DELETE ON fee_schedule_lines
                FOR EACH ROW EXECUTE FUNCTION fee_schedule_lines_guard();
        SQL);

        Schema::create('payment_gateways', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique(); // paystack, remita, bank
            $table->string('name');
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });

        Schema::table('students', function (Blueprint $table) {
            $table->string('study_mode', 20)->nullable()->after('current_level');
        });
    }

    public function down(): void
    {
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn('study_mode'));
        DB::unprepared('DROP TRIGGER IF EXISTS fee_schedule_lines_locked ON fee_schedule_lines; DROP FUNCTION IF EXISTS fee_schedule_lines_guard();');
        foreach (['payment_gateways', 'fee_schedule_lines', 'fee_schedules', 'fee_items', 'fee_categories'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
