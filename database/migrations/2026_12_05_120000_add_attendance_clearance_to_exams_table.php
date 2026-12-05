<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            if (! Schema::hasColumn('exams', 'enforce_attendance_clearance')) {
                $table->boolean('enforce_attendance_clearance')->default(false)->after('docket_printing_enabled');
            }
            if (! Schema::hasColumn('exams', 'min_attendance_percentage')) {
                $table->unsignedTinyInteger('min_attendance_percentage')->default(75)->after('enforce_attendance_clearance');
            }
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            foreach (['enforce_attendance_clearance', 'min_attendance_percentage'] as $col) {
                if (Schema::hasColumn('exams', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
