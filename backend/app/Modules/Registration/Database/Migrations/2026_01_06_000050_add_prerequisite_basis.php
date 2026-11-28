<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Prerequisites count as met once the course was registered, or only once it was passed (results exist from M6). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registration_policies', function (Blueprint $table) {
            $table->string('prerequisite_basis', 12)->default('passed');
        });
    }

    public function down(): void
    {
        Schema::table('registration_policies', fn (Blueprint $table) => $table->dropColumn('prerequisite_basis'));
    }
};
