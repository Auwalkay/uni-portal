<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;

class PruneAuditLogs extends Command
{
    protected $signature = 'audit:prune
        {--months=3 : Delete audit and activity logs older than this many months}
        {--chunk=5000 : Maximum rows to delete per batch}
        {--dry-run : Report how many rows would be deleted without modifying data}';

    protected $description = 'Prune audit_logs and activity_log entries older than 3 months in lock-safe chunks.';

    public function handle(): int
    {
        $months = max(1, (int) $this->option('months'));
        $chunkSize = max(100, (int) $this->option('chunk'));
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = now()->subMonths($months);

        $auditDeleted = $this->pruneTable(
            'audit_logs',
            $cutoff,
            $chunkSize,
            $dryRun
        );

        $activityDeleted = $this->pruneTable(
            config('activitylog.table_name', (new Activity())->getTable()),
            $cutoff,
            $chunkSize,
            $dryRun
        );

        $prefix = $dryRun ? '[DRY RUN] Would prune' : 'Pruned';
        $message = "{$prefix} {$auditDeleted} audit_logs and {$activityDeleted} activity_log rows older than {$months} month(s) (before {$cutoff->toDateTimeString()}).";

        $this->info($message);
        if (! $dryRun) {
            Log::info($message);
        }

        return self::SUCCESS;
    }

    protected function pruneTable(string $table, \Carbon\CarbonInterface $cutoff, int $chunkSize, bool $dryRun): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        if ($dryRun) {
            return DB::table($table)->where('created_at', '<', $cutoff)->count();
        }

        $totalDeleted = 0;

        do {
            $ids = DB::table($table)
                ->where('created_at', '<', $cutoff)
                ->orderBy('id')
                ->limit($chunkSize)
                ->pluck('id')
                ->all();

            if (empty($ids)) {
                break;
            }

            $deleted = DB::table($table)->whereIn('id', $ids)->delete();
            $totalDeleted += $deleted;
        } while (count($ids) === $chunkSize);

        return $totalDeleted;
    }
}
