<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A stage may name a fallback permission whose holders can decide once it is overdue long enough. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflow_stages', function (Blueprint $table) {
            $table->unsignedInteger('escalate_after_hours')->nullable()->after('due_in_hours');
            $table->string('escalation_permission_code', 100)->nullable()->after('escalate_after_hours');
        });
        Schema::table('workflow_instances', function (Blueprint $table) {
            $table->timestamp('escalated_at')->nullable()->after('reminded_at');
        });
    }

    public function down(): void
    {
        Schema::table('workflow_instances', fn (Blueprint $table) => $table->dropColumn('escalated_at'));
        Schema::table('workflow_stages', fn (Blueprint $table) => $table->dropColumn(['escalate_after_hours', 'escalation_permission_code']));
    }
};
