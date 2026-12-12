<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Invoices, transactions, receipts, ledger, adjustments, refunds and reconciliation (PRD 10.4 to 10.7). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('invoice_no', 30)->unique();
            $table->foreignId('person_id')->constrained('persons');
            $table->foreignId('student_id')->nullable()->constrained('students');
            $table->foreignId('academic_session_id')->nullable()->constrained('academic_sessions');
            $table->foreignId('semester_id')->nullable()->constrained('semesters');
            $table->foreignId('fee_schedule_id')->nullable()->constrained('fee_schedules');
            $table->string('purpose', 30); // school_fees, application_fee, acceptance_fee, other
            $table->string('description');
            $table->char('currency', 3)->default('NGN');
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('amount_paid', 14, 2)->default(0);
            $table->string('status', 20)->default('unpaid'); // unpaid, part_paid, paid, cancelled
            $table->date('due_on')->nullable();
            $table->json('snapshot')->nullable(); // the schedule and student facts used at issue
            $table->timestamp('issued_at');
            $table->foreignId('issued_by')->nullable()->constrained('users');
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['person_id', 'status']);
            $table->index(['academic_session_id', 'status']);
        });
        DB::statement("CREATE UNIQUE INDEX invoices_one_live_per_schedule ON invoices (student_id, fee_schedule_id) WHERE fee_schedule_id IS NOT NULL AND status <> 'cancelled'");

        Schema::create('fee_adjustments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('invoice_id')->constrained('invoices');
            $table->string('kind', 20); // waiver, scholarship, discount, sponsorship
            $table->decimal('amount', 14, 2);
            $table->string('sponsor')->nullable();
            $table->text('reason');
            $table->string('status', 20)->default('draft'); // in_review, returned, approved, rejected
            $table->foreignId('requested_by')->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices');
            $table->foreignId('fee_item_id')->nullable()->constrained('fee_items');
            $table->foreignId('fee_adjustment_id')->nullable()->constrained('fee_adjustments');
            $table->string('kind', 20); // charge, late_charge, waiver, scholarship, discount, sponsorship
            $table->string('description');
            $table->decimal('amount', 14, 2); // reductions are negative
            $table->boolean('mandatory')->default(true);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 40)->unique(); // ours, sent to the gateway as the order reference
            $table->foreignId('invoice_id')->constrained('invoices');
            $table->foreignId('person_id')->constrained('persons');
            $table->foreignId('student_id')->nullable()->constrained('students');
            $table->string('gateway', 20);
            $table->string('gateway_reference', 100)->nullable();
            $table->decimal('amount', 14, 2);
            $table->decimal('amount_received', 14, 2)->nullable();
            $table->decimal('refunded_amount', 14, 2)->default(0);
            $table->char('currency', 3)->default('NGN');
            $table->string('status', 20)->default('pending'); // pending, successful, failed, reversed, refunded, partially_refunded
            $table->string('authorization_url', 500)->nullable();
            $table->json('verification_response')->nullable();
            $table->json('evidence')->nullable(); // bank payments: paid_on, file path, name
            $table->foreignId('initiated_by')->nullable()->constrained('users');
            $table->date('paid_on')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('verified_via', 20)->nullable(); // webhook, requery, manual
            $table->foreignId('verified_by')->nullable()->constrained('users');
            $table->string('remarks', 1000)->nullable();
            $table->string('reconciliation_status', 20)->default('unreconciled'); // matched, discrepancy
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();
            $table->index(['invoice_id', 'status']);
            $table->index(['gateway', 'status']);
        });
        DB::statement("CREATE UNIQUE INDEX payment_transactions_gateway_ref ON payment_transactions (gateway, gateway_reference) WHERE gateway_reference IS NOT NULL AND status <> 'failed'");

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_transaction_id')->nullable()->constrained('payment_transactions');
            $table->string('gateway', 20);
            $table->string('type', 30); // initiate, webhook, requery, callback, manual
            $table->string('reference', 100)->nullable();
            $table->json('payload')->nullable();
            $table->boolean('signature_valid')->nullable();
            $table->string('result', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('receipt_no', 30)->unique();
            $table->foreignId('payment_transaction_id')->unique()->constrained('payment_transactions');
            $table->foreignId('invoice_id')->constrained('invoices');
            $table->foreignId('person_id')->constrained('persons');
            $table->decimal('amount', 14, 2);
            $table->timestamp('issued_at');
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('persons');
            $table->foreignId('student_id')->nullable()->constrained('students');
            $table->foreignId('invoice_id')->nullable()->constrained('invoices');
            $table->foreignId('payment_transaction_id')->nullable()->constrained('payment_transactions');
            $table->string('entry_type', 20); // charge, payment, adjustment, refund, cancellation
            $table->string('description');
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['person_id', 'id']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('payment_transaction_id')->constrained('payment_transactions');
            $table->decimal('amount', 14, 2);
            $table->text('reason');
            $table->string('status', 20)->default('draft'); // in_review, returned, approved, rejected, processed
            $table->foreignId('requested_by')->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users');
            $table->string('processed_reference', 100)->nullable();
            $table->timestamps();
        });

        Schema::create('reconciliation_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('gateway', 20);
            $table->string('file_name');
            $table->foreignId('uploaded_by')->constrained('users');
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('matched')->default(0);
            $table->unsignedInteger('discrepancies')->default(0);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('reconciliation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reconciliation_run_id')->constrained('reconciliation_runs')->cascadeOnDelete();
            $table->string('gateway_reference', 100);
            $table->decimal('amount', 14, 2);
            $table->date('paid_on')->nullable();
            $table->foreignId('payment_transaction_id')->nullable()->constrained('payment_transactions');
            $table->string('outcome', 20); // matched, amount_mismatch, not_found, not_successful
            $table->string('detail', 255)->nullable();
        });

        // Money history is never rewritten: ledger, lines, receipts and gateway events only grow.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION finance_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION '% is append-only', TG_TABLE_NAME;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER ledger_entries_append_only BEFORE UPDATE OR DELETE ON ledger_entries FOR EACH ROW EXECUTE FUNCTION finance_append_only();
            CREATE TRIGGER invoice_lines_append_only BEFORE UPDATE OR DELETE ON invoice_lines FOR EACH ROW EXECUTE FUNCTION finance_append_only();
            CREATE TRIGGER receipts_append_only BEFORE UPDATE OR DELETE ON receipts FOR EACH ROW EXECUTE FUNCTION finance_append_only();
            CREATE TRIGGER payment_events_append_only BEFORE UPDATE OR DELETE ON payment_events FOR EACH ROW EXECUTE FUNCTION finance_append_only();
            CREATE OR REPLACE FUNCTION payment_transactions_no_delete() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'payment transactions are never deleted';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER payment_transactions_keep BEFORE DELETE ON payment_transactions FOR EACH ROW EXECUTE FUNCTION payment_transactions_no_delete();
        SQL);

        Schema::table('admission_payments', function (Blueprint $table) {
            $table->foreignId('invoice_id')->nullable()->after('application_id')->constrained('invoices');
        });
    }

    public function down(): void
    {
        Schema::table('admission_payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('invoice_id'));
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS ledger_entries_append_only ON ledger_entries;
            DROP TRIGGER IF EXISTS invoice_lines_append_only ON invoice_lines;
            DROP TRIGGER IF EXISTS receipts_append_only ON receipts;
            DROP TRIGGER IF EXISTS payment_events_append_only ON payment_events;
            DROP TRIGGER IF EXISTS payment_transactions_keep ON payment_transactions;
            DROP FUNCTION IF EXISTS finance_append_only();
            DROP FUNCTION IF EXISTS payment_transactions_no_delete();
        SQL);
        foreach (['reconciliation_lines', 'reconciliation_runs', 'refunds', 'ledger_entries', 'receipts', 'payment_events', 'payment_transactions', 'invoice_lines', 'fee_adjustments', 'invoices'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
