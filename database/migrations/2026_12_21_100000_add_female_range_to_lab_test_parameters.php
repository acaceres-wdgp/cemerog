<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The reference range for women, when it differs from the men's (min/max) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lab_test_parameters', function (Blueprint $table) {
            $table->decimal('female_min', 12, 3)->nullable()->after('max');
            $table->decimal('female_max', 12, 3)->nullable()->after('female_min');
        });
    }

    public function down(): void
    {
        Schema::table('lab_test_parameters', function (Blueprint $table) {
            $table->dropColumn(['female_min', 'female_max']);
        });
    }
};
