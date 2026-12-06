<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fee_configurations') || ! Schema::hasColumn('fee_configurations', 'semester_id')) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            $column = DB::selectOne("SHOW COLUMNS FROM `fee_configurations` WHERE Field = 'semester_id'");
            $type = strtolower((string) ($column->Type ?? ''));

            if (! str_contains($type, 'char(36)')) {
                $fks = DB::select(
                    "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fee_configurations' AND COLUMN_NAME = 'semester_id' AND REFERENCED_TABLE_NAME IS NOT NULL"
                );

                Schema::table('fee_configurations', function (Blueprint $table) use ($fks) {
                    foreach ($fks as $fk) {
                        $table->dropForeign($fk->CONSTRAINT_NAME);
                    }
                });

                DB::statement('ALTER TABLE `fee_configurations` MODIFY `semester_id` CHAR(36) NULL');

                Schema::table('fee_configurations', function (Blueprint $table) {
                    $table->foreign('semester_id')->references('id')->on('semesters')->onDelete('cascade');
                });
            }
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE fee_configurations ALTER COLUMN semester_id TYPE uuid USING semester_id::uuid');
        }
    }

    public function down(): void
    {
        // Intentionally left as a no-op to avoid truncating UUID semester_id values.
    }
};
