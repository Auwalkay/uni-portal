<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_sessions', function (Blueprint $table) {
            $table->dateTime('second_semester_late_payment_deadline')->nullable()->after('late_fee_amount');
            $table->string('second_semester_late_fee_type', 20)->default('fixed')->after('second_semester_late_payment_deadline');
            $table->decimal('second_semester_late_fee_amount', 12, 2)->default(0)->after('second_semester_late_fee_type');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->boolean('second_semester_late_fine_applied')->default(false)->after('late_fine_applied');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('second_semester_late_fine_applied');
        });

        Schema::table('academic_sessions', function (Blueprint $table) {
            $table->dropColumn([
                'second_semester_late_payment_deadline',
                'second_semester_late_fee_type',
                'second_semester_late_fee_amount',
            ]);
        });
    }
};
