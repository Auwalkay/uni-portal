<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['audit_logs' => 'audit_logs_created_at_idx', 'activity_log' => 'activity_log_created_at_idx'] as $table => $indexName) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            try {
                Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
                    $blueprint->index('created_at', $indexName);
                });
            } catch (\Throwable $e) {
                // Index already exists
            }
        }
    }

    public function down(): void
    {
        foreach (['audit_logs' => 'audit_logs_created_at_idx', 'activity_log' => 'activity_log_created_at_idx'] as $table => $indexName) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            try {
                Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
                    $blueprint->dropIndex($indexName);
                });
            } catch (\Throwable $e) {
                // Index does not exist
            }
        }
    }
};
