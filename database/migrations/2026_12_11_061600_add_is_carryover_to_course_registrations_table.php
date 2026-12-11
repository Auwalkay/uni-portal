<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('course_registrations') && ! Schema::hasColumn('course_registrations', 'is_carryover')) {
            Schema::table('course_registrations', function (Blueprint $table) {
                $table->boolean('is_carryover')->default(false)->after('is_absent');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('course_registrations') && Schema::hasColumn('course_registrations', 'is_carryover')) {
            Schema::table('course_registrations', function (Blueprint $table) {
                $table->dropColumn('is_carryover');
            });
        }
    }
};
