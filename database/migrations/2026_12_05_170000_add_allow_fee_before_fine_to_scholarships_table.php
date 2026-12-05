<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scholarships', function (Blueprint $table) {
            if (! Schema::hasColumn('scholarships', 'allow_fee_before_fine')) {
                $table->boolean('allow_fee_before_fine')->default(false)->after('waives_late_fees');
            }
        });

        try {
            Schema::table('invoices', function (Blueprint $table) {
                $table->index(['session_id', 'type', 'status', 'late_fine_waived'], 'invoices_session_type_status_waived_idx');
            });
        } catch (\Throwable $e) {
            // Index already exists
        }
    }

    public function down(): void
    {
        Schema::table('scholarships', function (Blueprint $table) {
            if (Schema::hasColumn('scholarships', 'allow_fee_before_fine')) {
                $table->dropColumn('allow_fee_before_fine');
            }
        });

        try {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropIndex('invoices_session_type_status_waived_idx');
            });
        } catch (\Throwable $e) {
            // Index does not exist
        }
    }
};
