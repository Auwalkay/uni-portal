<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_schedules', function (Blueprint $table) {
            if (! Schema::hasColumn('exam_schedules', 'scripts_collected')) {
                $table->unsignedInteger('scripts_collected')->nullable()->after('instructions');
            }
            if (! Schema::hasColumn('exam_schedules', 'reconciled_by')) {
                $table->foreignUuid('reconciled_by')->nullable()->after('scripts_collected')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('exam_schedules', 'reconciled_at')) {
                $table->timestamp('reconciled_at')->nullable()->after('reconciled_by');
            }
            if (! Schema::hasColumn('exam_schedules', 'reconciliation_notes')) {
                $table->text('reconciliation_notes')->nullable()->after('reconciled_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('exam_schedules', function (Blueprint $table) {
            if (Schema::hasColumn('exam_schedules', 'reconciled_by')) {
                $table->dropConstrainedForeignId('reconciled_by');
            }
            foreach (['scripts_collected', 'reconciled_at', 'reconciliation_notes'] as $col) {
                if (Schema::hasColumn('exam_schedules', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
