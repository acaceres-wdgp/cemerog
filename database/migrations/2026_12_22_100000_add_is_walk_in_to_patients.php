<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A person who came from outside only for analyses or imaging, with just
 * name, age and sex: kept out of Pacientes and of the searches (ADR-036).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->boolean('is_walk_in')->default(false)->after('profile_incomplete');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn('is_walk_in');
        });
    }
};
