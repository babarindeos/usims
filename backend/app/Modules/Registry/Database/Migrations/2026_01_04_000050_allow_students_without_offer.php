<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Students who predate USIMS (returning students loaded from a legacy record) have no admission
 * offer here. Students admitted through USIMS still get exactly one offer each (the unique index stays).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', fn ($table) => $table->foreignId('admission_offer_id')->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('students', fn ($table) => $table->foreignId('admission_offer_id')->nullable(false)->change());
    }
};
